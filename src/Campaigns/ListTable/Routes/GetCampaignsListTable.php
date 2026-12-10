<?php

namespace Give\Campaigns\ListTable\Routes;

use Give\API\REST\V3\Routes\Campaigns\ValueObjects\CampaignRoute;
use Give\API\RestRoute;
use Give\Campaigns\ListTable\CampaignsListTable;
use Give\Campaigns\ListTable\Columns\RevenueColumn;
use Give\Campaigns\Models\Campaign;
use Give\Campaigns\Repositories\CampaignRepository;
use Give\Campaigns\Repositories\CampaignsDataRepository;
use Give\Campaigns\ValueObjects\CampaignStatus;
use Give\Framework\ListTable\ListCount;
use Give\Framework\Permissions\Facades\UserPermissions;
use Give\Framework\QueryBuilder\QueryBuilder;
use Give\Framework\QueryBuilder\WhereQueryBuilder;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * @since 4.0.0
 */
class GetCampaignsListTable implements RestRoute
{
    /**
     * @var string
     */
    protected $endpoint = 'campaigns/list-table';

    /**
     * @var WP_REST_Request
     */
    protected $request;

    /**
     * @var CampaignsListTable
     */
    protected $listTable;

    /**
     * @since 4.21.0 Add the statuses, start and end parameters, deprecate status, and add the withCount parameter and the count route.
     * @since 4.0.0
     */
    public function registerRoute(): void
    {
        $args = [
            'page' => [
                'type' => 'integer',
                'default' => 1,
                'minimum' => 1,
            ],
            'perPage' => [
                'type' => 'integer',
                'default' => 30,
                'minimum' => 1,
            ],
            'search' => [
                'type' => 'string',
                'required' => false,
                'sanitize_callback' => 'sanitize_text_field',
            ],
            'status' => [
                'type' => 'string',
                'required' => false,
                'sanitize_callback' => 'sanitize_text_field',
                'description' => 'Deprecated: use "statuses". "any" hides archived campaigns and "inactive" means archived.',
            ],
            'statuses' => [
                'type' => 'array',
                'required' => false,
                'default' => [],
                'maxItems' => 50,
                'items' => [
                    'type' => 'string',
                    'enum' => array_column(CampaignStatus::vocabulary()->toArray(), 'value'),
                ],
                'description' => 'Filter campaigns by one or more stored statuses. At most 50. When set, "status" is ignored.',
            ],
            'start' => [
                'type' => 'string',
                'required' => false,
                'format' => 'date-time',
                'description' => 'Only campaigns created on or after this date and time. Send the site\'s local time with seconds and no offset, such as 2025-04-10T14:30:00: it is compared as stored.',
            ],
            'end' => [
                'type' => 'string',
                'required' => false,
                'format' => 'date-time',
                'description' => 'Only campaigns created on or before this date and time. Send the site\'s local time with seconds and no offset, such as 2025-04-10T14:30:00: it is compared as stored.',
            ],
            'sortColumn' => [
                'type' => 'string',
                'default' => 'id',
                'sanitize_callback' => 'sanitize_text_field',
            ],
            'sortDirection' => [
                'type' => 'string',
                'default' => 'asc',
                'enum' => ['asc', 'desc'],
            ],
            'locale' => [
                'type' => 'string',
                'required' => false,
                'default' => get_locale(),
            ],
        ];

        register_rest_route(
            CampaignRoute::NAMESPACE,
            $this->endpoint,
            [
                [
                    'methods' => WP_REST_Server::READABLE,
                    'callback' => [$this, 'handleRequest'],
                    'permission_callback' => [$this, 'permissionsCheck'],
                ],
                'args' => $args + ListCount::arguments(),
            ]
        );

        register_rest_route(
            CampaignRoute::NAMESPACE,
            $this->endpoint . '/count',
            [
                [
                    'methods' => WP_REST_Server::READABLE,
                    'callback' => [$this, 'handleCountRequest'],
                    'permission_callback' => [$this, 'permissionsCheck'],
                ],
                'args' => $args,
            ]
        );
    }

    /**
     * @since 4.21.0 Skip the total when the request sends withCount=false.
     * @since 4.12.0 add support for sorting by revenue column
     * @since 4.0.0
     */
    public function handleRequest(WP_REST_Request $request): WP_REST_Response
    {
        $this->request = $request;
        $this->listTable = give(CampaignsListTable::class);
        $sortColumns = $this->listTable->getSortColumnById($request->get_param('sortColumn') ?: 'id');
        $sortDirection = $request->get_param('sortDirection') ?: 'desc';

        // Nothing matching ends the request early, so the total is read first when it is asked for.
        $campaignsCount = ListCount::isRequested($request) ? $this->getTotalCampaignsCount() : null;

        if ($campaignsCount === 0) {
            return new WP_REST_Response(
                [
                    'items' => [],
                ] + ListCount::totals(0, $request)
            );
        }

        list($campaigns, $hasNextPage) = ListCount::trim($request, $this->getCampaigns());

        $ids = array_map(function (Campaign $campaign) {
            return $campaign->id;
        }, $campaigns);

        $campaignsData = CampaignsDataRepository::campaigns($ids);

        // Sort by revenue column
        if (in_array(RevenueColumn::getId(), $sortColumns)) {
            usort($campaigns, function(Campaign $a, Campaign $b) use ($campaignsData, $sortDirection) {
                return $sortDirection === 'asc'
                    ? $campaignsData->getRevenue($a) <=> $campaignsData->getRevenue($b)
                    : $campaignsData->getRevenue($b) <=> $campaignsData->getRevenue($a);
            });
        }

        $this->listTable
            ->setData($campaignsData)
            ->items($campaigns, $this->request->get_param('locale') ?? '');

        $items = $this->listTable->getItems();

        foreach ($items as $i => $item) {
            $items[$i]['titleRaw'] = $campaigns[$i]->title;
        }

        return new WP_REST_Response(
            [
                'items' => $items,
            ] + $this->getPaging($campaignsCount, $hasNextPage)
        );
    }

    /**
     * The total and page count, or only whether another page follows when the request skips the total.
     *
     * @since 4.21.0
     */
    private function getPaging(?int $total, bool $hasNextPage): array
    {
        if ($total === null) {
            return ['hasNextPage' => $hasNextPage];
        }

        return ListCount::totals($total, $this->request);
    }

    /**
     * The total for the same filters as the list, without its rows. It reads the total the same
     * way the list does, so the two cannot disagree.
     *
     * @since 4.21.0
     */
    public function handleCountRequest(WP_REST_Request $request): WP_REST_Response
    {
        $this->request = $request;

        return ListCount::response($this->getTotalCampaignsCount(), $request);
    }

    /**
     * @since 4.21.0 Read one more row when the request skips the total.
     * @since 4.12.0 remove revenue column from sort
     * @since 4.0.0
     */
    public function getCampaigns(): array
    {
        $page = $this->request->get_param('page');
        $perPage = $this->request->get_param('perPage');
        $sortColumns = $this->listTable->getSortColumnById($this->request->get_param('sortColumn') ?: 'id');
        $sortDirection = $this->request->get_param('sortDirection') ?: 'desc';

        $query = give(CampaignRepository::class)->prepareQuery();
        $query = $this->getWhereConditions($query);

        foreach ($sortColumns as $sortColumn) {
            if (RevenueColumn::getId() === $sortColumn) {
                continue;
            }

            $query->orderBy($sortColumn, $sortDirection);
        }

        $query->limit(ListCount::limit($this->request))
            ->offset(($page - 1) * $perPage);

        $campaigns = $query->getAll();

        if ( ! $campaigns) {
            return [];
        }

        return $campaigns;
    }

    /**
     * @since 4.0.0
     */
    public function getTotalCampaignsCount(): int
    {
        $query = Campaign::query();
        $query = $this->getWhereConditions($query);

        return $query->count();
    }

    /**
     * @since 4.21.0 Add statuses and created date range filters, and group the search LIKEs so other filters apply to them
     * @since 4.0.0
     */
    private function getWhereConditions(QueryBuilder $query): QueryBuilder
    {
        $search = $this->request->get_param('search');
        $status = $this->request->get_param('status');
        $statuses = array_values(array_filter((array)$this->request->get_param('statuses'), 'is_string'));
        $start = $this->request->get_param('start');
        $end = $this->request->get_param('end');

        if ($search) {
            if (ctype_digit($search)) {
                $query->where('id', $search);
            } else {
                $query->where(static function (WhereQueryBuilder $builder) use ($search) {
                    $builder
                        ->whereLike('campaign_title', $search)
                        ->orWhereLike('short_desc', $search);
                });
            }
        }

        if ($statuses) {
            $query->whereIn('status', $statuses);
        } elseif ($status === 'any') {
            /**
             * @deprecated Kept for old callers of "status". Use "statuses" with the stored values instead.
             */
            $query->where('status', 'archived', '!=');
        } elseif ($status === 'inactive') {
            /**
             * @deprecated Old callers send "inactive" to mean archived. Use "statuses=archived" instead.
             */
            $query->where('status', 'archived');
        } elseif ($status) {
            $query->where('status', $status);
        }

        if ($start && $end) {
            $query->whereBetween('date_created', $start, $end);
        } elseif ($start) {
            $query->where('date_created', $start, '>=');
        } elseif ($end) {
            $query->where('date_created', $end, '<=');
        }

        return $query;
    }

    /**
     * @since 4.14.0 update permission capability to use facade
     * @since 4.3.1 update permissions
     * @since 4.0.0
     *
     * @return bool|WP_Error
     */
    public function permissionsCheck()
    {
        if (UserPermissions::campaigns()->canView()) {
            return true;
        }

        return new WP_Error(
            'rest_forbidden',
            __("You don't have permission to view Campaigns", 'give'),
            ['status' => is_user_logged_in() ? 403 : 401]
        );
    }
}
