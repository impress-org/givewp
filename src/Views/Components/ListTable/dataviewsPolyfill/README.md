# DataViews polyfill

Code here exists only to make the bundled `@wordpress/dataviews` (22.2.0) look like a WordPress screen that
differs from it. Nothing else belongs here: Give's own design choices stay next to their components.

**Review every entry each time the `@wordpress/dataviews` version changes.** `polyfillVersion.test.ts` fails
until you do. Details are in
[list-tables.md](../../../../../docs/architecture/list-tables.md#dataviews-polyfill-review-at-every-dataviews-upgrade).

| What | Where | At an upgrade |
|:--|:--|:--|
| Free width shared between all columns, like the Pages screen | `_polyfill.scss` | Keep while the first data column takes all the free width. Check the class names and measure again. |
