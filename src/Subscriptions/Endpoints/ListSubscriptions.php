<?php

namespace Give\Subscriptions\Endpoints;

use Give\Donations\ValueObjects\DonationMetaKeys;
use Give\Donors\ValueObjects\DonorMetaKeys;
use Give\Framework\Database\DB;
use Give\Framework\ListTable\ListCount;
use Give\Framework\QueryBuilder\QueryBuilder;
use Give\Subscriptions\ListTable\SubscriptionsListTable;
use Give\Subscriptions\ValueObjects\SubscriptionMode;
use Give\Subscriptions\ValueObjects\SubscriptionStatus;
use WP_REST_Request;
use WP_REST_Response;

class ListSubscriptions extends Endpoint
{
    /**
     * @var string
     */
    protected $endpoint = 'admin/subscriptions';

    /**
     * @var WP_REST_Request
     */
    protected $request;

    /**
     * @var SubscriptionsListTable
     */
    protected $listTable;

    /**
     * @inheritDoc
     *
     * @since 4.21.0 Accept a list of campaign IDs, and add the withCount parameter and the count route.
     * @since 4.12.0 Add format parameter to start and end dates, replacing custom validation callback
     */
    public function registerRoute()
    {
        $args = [
            'page' => [
                'type' => 'integer',
                'required' => false,
                'default' => 1,
                'minimum' => 1
            ],
            'perPage' => [
                'type' => 'integer',
                'required' => false,
                'default' => 30,
                'minimum' => 1
            ],
            'donations' => [
                'type' => 'integer',
                'required' => false,
                'default' => 0
            ],
            'search' => [
                'type' => 'string',
                'required' => false
            ],
            'start' => [
                'type' => 'string',
                'required' => false,
                'format' => 'date-time'
            ],
            'campaignId' => [
                'type' => 'array',
                'required' => false,
                'default' => [],
                'maxItems' => 50,
                'items' => [
                    'type' => 'integer',
                ],
                'description' => 'Filter subscriptions by one or more campaign IDs, at most 50. A 0 is ignored.',
            ],
            'end' => [
                'type' => 'string',
                'required' => false,
                'format' => 'date-time'
            ],
            'sortColumn' => [
                'type' => 'string',
                'required' => false,
                'sanitize_callback' => 'sanitize_text_field',
            ],
            'sortDirection' => [
                'type' => 'string',
                'required' => false,
                'enum' => [
                    'asc',
                    'desc',
                ],
            ],
            'locale' => [
                'type' => 'string',
                'required' => false,
                'default' => get_locale(),
            ],
            'testMode' => [
                'type' => 'boolean',
                'required' => false,
                'default' => give_is_test_mode(),
            ],
            'return' => [
                'type' => 'string',
                'required' => false,
                'default' => 'columns',
                'enum' => [
                    'model',
                    'columns',
                ],
            ],
            'status' => [
                'type' => 'array',
                'required' => false,
                'items' => [
                    'type' => 'string',
                    'enum' => array_values(SubscriptionStatus::toArray()),
                ],
                'description' => 'Filter subscriptions by status. Accepts comma-separated list of SubscriptionStatus values (e.g., "active,expired,pending"). If not provided, excludes trash subscriptions by default.'
            ],
        ];

        register_rest_route(
            'give-api/v2',
            $this->endpoint,
            [
                [
                    'methods' => 'GET',
                    'callback' => [$this, 'handleRequest'],
                    'permission_callback' => [$this, 'permissionsCheck'],
                ],
                'args' => $args + ListCount::arguments(),
            ]
        );

        register_rest_route(
            'give-api/v2',
            $this->endpoint . '/count',
            [
                [
                    'methods' => 'GET',
                    'callback' => [$this, 'handleCountRequest'],
                    'permission_callback' => [$this, 'permissionsCheck'],
                ],
                'args' => $args,
            ]
        );
    }

    /**
     * @since 4.21.0 Skip the total when the request sends withCount=false.
     * @since 2.24.0
     *
     * @param WP_REST_Request $request
     *
     * @return WP_REST_Response
     */
    public function handleRequest(WP_REST_Request $request): WP_REST_Response
    {
        $this->request = $request;
        $this->listTable = give(SubscriptionsListTable::class);

        list($subscriptions, $hasNextPage) = ListCount::trim($request, $this->getSubscriptions());

        if ('model' === $this->request->get_param('return')) {
            $items = $subscriptions;
        } else {
            $this->listTable->items($subscriptions, $this->request->get_param('locale') ?? '');
            $items = $this->listTable->getItems();
        }

        return new WP_REST_Response(
            [
                'items' => $items,
            ] + $this->getPaging($hasNextPage)
        );
    }

    /**
     * The total and page count, or only whether another page follows when the request skips the total.
     *
     * @since 4.21.0
     */
    private function getPaging(bool $hasNextPage): array
    {
        if (!ListCount::isRequested($this->request)) {
            return ['hasNextPage' => $hasNextPage];
        }

        return ListCount::totals($this->getTotalSubscriptionsCount(), $this->request);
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

        return ListCount::response($this->getTotalSubscriptionsCount(), $request);
    }

    /**
     * @since 4.21.0 Read one more row when the request skips the total.
     * @since 4.12.0 add sort by donor name
     * @since 2.24.0
     *
     * @return array
     */
    public function getSubscriptions(): array
    {
        $page = $this->request->get_param('page');
        $perPage = $this->request->get_param('perPage');
        $sortColumns = $this->listTable->getSortColumnById($this->request->get_param('sortColumn') ?: 'id');
        $sortDirection = $this->request->get_param('sortDirection') ?: 'desc';

        $query = give()->subscriptions->prepareQuery();

        if ('donorName' === $sortColumns[0]) {
            $query->attachMeta(
                'give_donormeta',
                'customer_id',
                'donor_id',
                [DonorMetaKeys::FIRST_NAME, 'firstName'],
                [DonorMetaKeys::LAST_NAME, 'lastName']
            );
            $sortColumns = ['firstName', 'lastName'];
        }

        $query = $this->getWhereConditions($query);

        foreach ($sortColumns as $sortColumn) {
            $query->orderBy($sortColumn, $sortDirection);
        }

        $query->limit(ListCount::limit($this->request))
            ->offset(($page - 1) * $perPage);

        $subscriptions = $query->getAll();

        if (!$subscriptions) {
            return [];
        }

        return $subscriptions;
    }

    /**
     * @since 2.24.0
     *
     * @return int
     */
    public function getTotalSubscriptionsCount(): int
    {
        $query = DB::table('give_subscriptions')->groupBy('payment_mode');
        $query = $this->getWhereConditions($query);

        return $query->count();
    }

    /**
     * @since 4.21.0 Accept several campaign IDs.
     * @since 4.18.0 Filter payment mode in WHERE instead of HAVING so the database can use indexes
     * @since 4.12.0 Add "status" where condition
     * @since 4.11.0 fix search by donor name or email
     * @since 2.24.0 Replace Query Builder with Subscriptions model
     * @since 2.21.0
     *
     * @param QueryBuilder $query
     *
     * @return QueryBuilder
     */
    private function getWhereConditions(QueryBuilder $query): QueryBuilder
    {
        $search = $this->request->get_param('search');
        $start = $this->request->get_param('start');
        $end = $this->request->get_param('end');
        $campaignIds = array_values(array_filter(array_map('intval', (array)$this->request->get_param('campaignId'))));
        $testMode = $this->request->get_param('testMode');
        $status = $this->request->get_param('status');

        if (!empty($status)) {
            $query->whereIn('status', $status);
        } else {
            // Default behavior: exclude trashed subscriptions
            $query->where('status', SubscriptionStatus::TRASHED, '<>');
        }

        if ($search) {
            if (ctype_digit($search)) {
                $query->where('id', $search);
            } else {
                $query->whereIn('customer_id', static function (QueryBuilder $builder) use ($search) {
                    $builder
                        ->from('give_donors')
                        ->distinct()
                        ->select('id')
                        ->whereLike('name', $search)
                        ->orWhereLike('email', $search);
                });
            }
        }

        if ($start && $end) {
            $query->whereBetween('created', $start, $end);
        } elseif ($start) {
            $query->where('created', $start, '>=');
        } elseif ($end) {
            $query->where('created', $end, '<=');
        }

        if ($campaignIds) {
            $query
                ->whereIn('id', static function (QueryBuilder $builder) use ($campaignIds) {
                    $builder
                        ->from('give_donationmeta')
                        ->distinct()
                        ->select('meta_value')
                        ->where('meta_key', DonationMetaKeys::SUBSCRIPTION_ID)
                        ->whereIn('donation_id', static function (QueryBuilder $builder) use ($campaignIds) {
                            $builder
                                ->from('give_donationmeta')
                                ->select('donation_id')
                                ->where('meta_key', DonationMetaKeys::CAMPAIGN_ID)
                                ->whereIn('meta_value', $campaignIds);
                        });
                });
        }

        $query->where('payment_mode', $testMode ? SubscriptionMode::TEST : SubscriptionMode::LIVE);

        return $query;
    }
}
