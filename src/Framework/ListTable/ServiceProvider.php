<?php

namespace Give\Framework\ListTable;

use Give\Framework\ListTable\Actions\RegisterListTableAssets;
use Give\Framework\ListTable\FilterOptions\FilterOptionSources;
use Give\Framework\ListTable\FilterOptions\ListTableFilterOptionsController;
use Give\Framework\ListTable\Layouts\ListTableLayoutController;
use Give\Framework\ListTable\Layouts\ListTableLayoutStore;
use Give\Framework\ListTable\Layouts\ListTableLayoutValidator;
use Give\Framework\ListTable\Layouts\ListTableScreens;
use Give\Framework\ListTable\Layouts\PrintListTableLayouts;
use Give\Helpers\Hooks;
use Give\ServiceProviders\ServiceProvider as ServiceProviderInterface;

/**
 * @since 4.21.0
 */
class ServiceProvider implements ServiceProviderInterface
{
    /**
     * @since 4.21.0
     */
    public function register()
    {
        give()->singleton(ListTableScreens::class);
        give()->singleton(ListTableLayoutStore::class);
        give()->singleton(ListTableLayoutValidator::class);
        give()->singleton(FilterOptionSources::class);
    }

    /**
     * Registers before the list screens enqueue their scripts, which happens at the default priority.
     *
     * @since 4.21.0
     */
    public function boot()
    {
        Hooks::addAction('admin_enqueue_scripts', RegisterListTableAssets::class, '__invoke', 5);
        Hooks::addAction('admin_enqueue_scripts', PrintListTableLayouts::class, '__invoke', 6);
        Hooks::addAction('rest_api_init', ListTableLayoutController::class, 'registerRoutes');
        Hooks::addAction('rest_api_init', ListTableFilterOptionsController::class, 'registerRoutes');
    }
}
