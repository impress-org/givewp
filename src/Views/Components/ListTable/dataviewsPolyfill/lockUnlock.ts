// @ts-ignore -- the package ships no types, and webpack maps it to the script WordPress registers.
import {__dangerousOptInToUnstableAPIsOnlyForCoreModules} from '@wordpress/private-apis';
import kebabCase from './kebabCase';

const core = __dangerousOptInToUnstableAPIsOnlyForCoreModules(
    'I acknowledge private features are not for use in themes or plugins and doing so will break in the next version of WordPress.',
    '@wordpress/dataviews'
);

export const lock = core.lock;

/**
 * Takes the place of the `lock-unlock` module of `@wordpress/dataviews` (see webpack.config.js). WordPress
 * 7.2 no longer shares `kebabCase`, which DataViews calls to open an action's modal, so it is added when
 * missing. The prototype keeps WordPress's own members untouched, including its getters.
 *
 * @since TBD
 */
export function unlock(object: object) {
    const apis = core.unlock(object);

    return 'kebabCase' in apis ? apis : Object.create(apis, {kebabCase: {value: kebabCase}});
}
