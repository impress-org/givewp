/**
 * The widest narrow layout, in px: at and below it the page stacks and the list shows cards. Keep it equal
 * to `$givewp-list-table-narrow` in `_breakpoints.scss`, which the styles use for the same switch.
 *
 * @since 4.21.0
 */
export const NARROW_LAYOUT_MAX_WIDTH = 782;

/**
 * The media query for the narrow list layout.
 *
 * @since 4.21.0
 */
export const NARROW_LAYOUT_QUERY = `(max-width: ${NARROW_LAYOUT_MAX_WIDTH}px)`;
