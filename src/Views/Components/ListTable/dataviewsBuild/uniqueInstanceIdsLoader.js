/**
 * Webpack loader for the DataViews build made for plugins (`@wordpress/dataviews/build-wp`).
 *
 * That build carries its own copy of `useInstanceId`, which counts from zero like the one in
 * WordPress. A DataViews row checkbox and a filter checkbox of ours then get the same id, so
 * clicking a filter label selects the table rows instead. This marks the ids of the bundled copy.
 *
 * @since 4.21.0
 */
const BUNDLED_ID = 'const id = createId(object);';
const MARKED_ID = 'const id = `dv${createId(object)}`;';

module.exports = function uniqueInstanceIdsLoader(source) {
    const parts = source.split(BUNDLED_ID);

    // Stop the build instead of shipping duplicate ids when a DataViews update changes this code.
    if (parts.length !== 2) {
        throw new Error(`Expected "${BUNDLED_ID}" once in DataViews, found it ${parts.length - 1} times.`);
    }

    return parts.join(MARKED_ID);
};
