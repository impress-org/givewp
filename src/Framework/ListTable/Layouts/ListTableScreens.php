<?php

namespace Give\Framework\ListTable\Layouts;

use Give\Framework\Permissions\Facades\UserPermissions;
use Give\Framework\Permissions\UserPermission;

/**
 * The closed list of list table screens that can store a layout, and the permission each one needs.
 *
 * A screen uses the same permission as the admin page that shows it. The two embedded tables use the
 * permission of the details page that hosts them. The list is closed on purpose: there is no filter.
 *
 * @since 4.21.0
 */
class ListTableScreens
{
    /**
     * @since 4.21.0
     *
     * @return string[]
     */
    public function keys(): array
    {
        return array_keys($this->permissions());
    }

    /**
     * @since 4.21.0
     */
    public function has(string $screen): bool
    {
        return array_key_exists($screen, $this->permissions());
    }

    /**
     * @since 4.21.0
     */
    public function currentUserCanView(string $screen): bool
    {
        if (!is_user_logged_in()) {
            return false;
        }

        $permission = $this->permission($screen);

        return $permission ? $permission->canView() : false;
    }

    /**
     * @since 4.21.0
     *
     * @return string[]
     */
    public function viewableByCurrentUser(): array
    {
        return array_values(array_filter($this->keys(), [$this, 'currentUserCanView']));
    }

    /**
     * @since 4.21.0
     */
    private function permission(string $screen): ?UserPermission
    {
        return $this->permissions()[$screen] ?? null;
    }

    /**
     * @since 4.21.0
     *
     * @return array<string, UserPermission>
     */
    private function permissions(): array
    {
        return [
            'campaigns' => UserPermissions::campaigns(),
            'donation-forms' => UserPermissions::donationForms(),
            'campaign-forms' => UserPermissions::campaigns(),
            'donations' => UserPermissions::donations(),
            'donors' => UserPermissions::donors(),
            'subscriptions' => UserPermissions::subscriptions(),
            'event-tickets' => UserPermissions::events(),
            'subscription-donations' => UserPermissions::subscriptions(),
        ];
    }
}
