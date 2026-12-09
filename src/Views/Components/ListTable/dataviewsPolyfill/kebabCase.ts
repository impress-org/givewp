/**
 * DataViews only uses this to build a CSS class from an action id.
 *
 * @since TBD
 */
export default function kebabCase(value: unknown): string {
    return String(value ?? '')
        .replace(/([a-z0-9])([A-Z])/g, '$1-$2')
        .replace(/[^a-zA-Z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .toLowerCase();
}
