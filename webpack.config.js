/**
 * External Dependencies
 */
const fs = require('fs');
const path = require('path');
const webpack = require('webpack');
const CopyWebpackPlugin = require('copy-webpack-plugin');
const RtlCssPlugin = require('rtlcss-webpack-plugin');
const ForkTsCheckerWebpackPlugin = require('fork-ts-checker-webpack-plugin');

/**
 * WordPress Dependencies
 */
const defaultConfig = require('@wordpress/scripts/config/webpack.config.js');

/**
 * Production flag
 */
const isProduction = defaultConfig.mode === 'production';

/**
 * Helper for getting the path to the src directory.
 *
 * @param {string} relativePath
 * @returns {string}
 */
function srcPath(relativePath) {
    return path.resolve(process.cwd(), 'src', relativePath);
}

/**
 * Helper for getting the path to the assets directory.
 *
 * @param {string} relativePath
 * @returns {string}
 */
function assetPath(relativePath) {
    return path.resolve(process.cwd(), 'assets', relativePath);
}

/**
 * Helper for getting the path to the includes directory.
 *
 * @param {string} relativePath
 * @returns {string}
 */
function includesPath(relativePath) {
    return path.resolve(process.cwd(), 'includes', relativePath);
}

/**
 * Files from before Give 3.0
 */
const legacyStyleEntry = {
    'assets/dist/css/embed-form': assetPath('src/css/frontend/embed-form.scss'),
    'assets/dist/css/give': assetPath('src/css/frontend/give-frontend.scss'),
    'assets/dist/css/admin-block-editor': assetPath('src/css/admin/block-editor.scss'),
    'assets/dist/css/admin': assetPath('src/css/admin/give-admin.scss'),
    'assets/dist/css/admin-global': assetPath('src/css/admin/give-admin-global.scss'),
    'assets/dist/css/admin-setup': assetPath('src/css/admin/setup.scss'),
    'assets/dist/css/admin-shortcode-button': assetPath('src/css/admin/shortcodes.scss'),
    'assets/dist/css/plugin-deactivation-survey': assetPath('src/css/admin/plugin-deactivation-survey.scss'),
    'assets/dist/css/admin-widgets': assetPath('src/css/admin/widgets.scss'),
    'assets/dist/css/admin-paypal-commerce': assetPath('src/css/admin/paypal-commerce.scss'),
    'assets/dist/css/give-sequoia-template': srcPath('Views/Form/Templates/Sequoia/assets/css/form.scss'),
    'assets/dist/css/give-classic-template': srcPath('Views/Form/Templates/Classic/resources/css/form.scss'),
    'assets/dist/css/multi-form-goal-block': srcPath('MultiFormGoals/resources/css/common.scss'),
    'assets/dist/css/give-donation-summary': srcPath('DonationSummary/resources/css/summary.scss'),
    'assets/dist/css/admin-stellarwp-sales-banner': srcPath(
        'Promotions/InPluginUpsells/resources/css/stellarwp-sales-banner.scss'
    ),
    'assets/dist/css/give-donation-forms-load-async-data': srcPath(
        'DonationForms/AsyncData/resources/loadAsyncData.scss'
    ),
    'assets/dist/css/design-system/foundation': path.resolve(
        __dirname,
        'node_modules/@givewp/design-system-foundation/css/foundation.css'
    ),
    // intl-tel-input styles for the legacy donor screen phone field (IntlTelInput::getCssUrl()). Built
    // as an entry so its flag images resolve to the copies webpack already emits in build/images.
    'assets/dist/css/intl-tel-input': path.resolve(__dirname, 'node_modules/intl-tel-input/build/css/intlTelInput.css'),
};

/**
 * Files from before Give 3.0
 */
const legacyScriptsEntry = {
    'assets/dist/js/give': assetPath('src/js/frontend/give.js'),
    'assets/dist/js/give-stripe': assetPath('src/js/frontend/give-stripe.js'),
    'assets/dist/js/give-stripe-sepa': assetPath('src/js/frontend/give-stripe-sepa.js'),
    'assets/dist/js/give-stripe-becs': assetPath('src/js/frontend/give-stripe-becs.js'),
    'assets/dist/js/paypal-commerce': assetPath('src/js/frontend/paypal-commerce/index.js'),
    'assets/dist/js/admin': assetPath('src/js/admin/admin.js'),
    'assets/dist/js/admin-setup': assetPath('src/js/admin/admin-setup.js'),
    'assets/dist/js/plugin-deactivation-survey': assetPath('src/js/admin/plugin-deactivation-survey.js'),
    'assets/dist/js/admin-add-ons': assetPath('src/js/admin/admin-add-ons.js'),
    'assets/dist/js/admin-widgets': assetPath('src/js/admin/admin-widgets.js'),
    'assets/dist/js/admin-reports': assetPath('src/js/admin/reports/app.js'),
    'assets/dist/js/admin-reports-widget': assetPath('src/js/admin/reports/widget.js'),
    'assets/dist/js/admin-onboarding-wizard': assetPath('src/js/admin/onboarding-wizard/index.js'),
    'assets/dist/js/admin-shortcodes': includesPath('admin/shortcodes/admin-shortcodes.js'),
    'assets/dist/js/give-sequoia-template': srcPath('Views/Form/Templates/Sequoia/assets/js/form.js'),
    'assets/dist/js/give-classic-template': srcPath('Views/Form/Templates/Classic/resources/js/form.js'),
    'assets/dist/js/donor-dashboards-app': srcPath('DonorDashboards/resources/js/app/index.js'),
    'assets/dist/js/donor-dashboards-block': srcPath('DonorDashboards/resources/js/block/index.js'),
    'assets/dist/js/give-log-list-table-app': srcPath('Log/Admin/index.js'),
    'assets/dist/js/give-migrations-list-table-app': srcPath('MigrationLog/Admin/index.js'),
    'assets/dist/js/give-donation-summary': srcPath('DonationSummary/resources/js/summary.js'),
    'assets/dist/js/admin-upsell-addons-page': srcPath('Promotions/InPluginUpsells/resources/js/addons-admin-page.js'),
    'assets/dist/js/give-donation-forms-load-async-data': srcPath('DonationForms/AsyncData/resources/loadAsyncData.js'),
    'assets/dist/js/give-admin-donation-forms': srcPath('DonationForms/V2/resources/admin-donation-forms.tsx'),
    'assets/dist/js/give-edit-v2form': srcPath('DonationForms/V2/resources/edit-v2form.tsx'),
    'assets/dist/js/give-add-v2form': srcPath('DonationForms/V2/resources/add-v2form.tsx'),
    'assets/dist/js/give-admin-donors': srcPath('Donors/resources/admin-donors.tsx'),
    'assets/dist/js/give-admin-donations': srcPath('Donations/resources/index.tsx'),
    'assets/dist/js/give-admin-event-tickets': srcPath('EventTickets/resources/admin/events-list-table.tsx'),
    'assets/dist/js/give-admin-event-tickets-details': srcPath('EventTickets/resources/admin/event-details.tsx'),
    'assets/dist/js/give-admin-subscriptions': srcPath('Subscriptions/resources/admin-subscriptions.tsx'),
    'assets/dist/js/admin-upsell-sale-banner': srcPath('Promotions/InPluginUpsells/resources/js/sale-banner.js'),
    'assets/dist/js/donation-options': srcPath('Promotions/InPluginUpsells/resources/js/donation-options.ts'),
    'assets/dist/js/payment-gateway': srcPath('Promotions/InPluginUpsells/resources/js/payment-gateway.ts'),
    'assets/dist/js/welcome-banner': srcPath('Promotions/WelcomeBanner/resources/js/index.tsx'),
    'assets/dist/js/parent-page': assetPath('src/js/plugins/form-template/parent-page.js'),
    'assets/dist/js/utils': assetPath('src/js/plugins/form-template/utils.js'),
    'assets/dist/js/iframe-content': assetPath('src/js/plugins/form-template/iframe-content.js'),
};

/**
 * Entries that render an admin list table and load the shared `givewp-list-table` chunk.
 */
const LIST_TABLE_ENTRIES = [
    'campaignListTable',
    'campaignDetails',
    'subscriptionDetails',
    'assets/dist/js/give-admin-donation-forms',
    'assets/dist/js/give-admin-donations',
    'assets/dist/js/give-admin-donors',
    'assets/dist/js/give-admin-event-tickets',
    'assets/dist/js/give-admin-subscriptions',
];

/**
 * Modules that go into the shared list table chunk: DataViews, the packages it bundles, and the
 * shared list table components.
 */
const LIST_TABLE_SHARED_MODULES =
    /[\\/](node_modules[\\/](@wordpress[\\/](dataviews|icons|primitives)|@ariakit|@floating-ui|date-fns|remove-accents|deepmerge|fast-deep-equal|colord|clsx)|src[\\/]Views[\\/]Components[\\/]ListTable)[\\/]/;

/**
 * Alias
 * @see https://webpack.js.org/configuration/resolve/#resolvealias
 */
const alias = {
    '@givewp/forms/types': srcPath('DonationForms/resources/types.ts'),
    '@givewp/forms/propTypes': srcPath('DonationForms/resources/propTypes.ts'),
    '@givewp/forms/app': srcPath('DonationForms/resources/app'),
    '@givewp/forms/registrars': srcPath('DonationForms/resources/registrars'),
    '@givewp/forms/shared': srcPath('DonationForms/resources/shared'),
    '@givewp/form-builder': srcPath('FormBuilder/resources/js/form-builder/src'),
    '@givewp/form-builder/registrars': srcPath('FormBuilder/resources/js/registrars/index.ts'),
    '@givewp/components': srcPath('Views/Components/'),
    '@givewp/css': path.resolve(__dirname, 'assets/src/css/'),
    '@givewp/promotions': path.resolve(__dirname, 'src/Promotions/sharedResources/'),
    '@givewp/src': path.resolve(__dirname, 'src/'),
    '@givewp/campaigns': srcPath('Campaigns/resources'),
    '@givewp/donors': srcPath('Donors/resources'),
    '@givewp/donations': srcPath('Donations/resources'),
    '@givewp/subscriptions': srcPath('Subscriptions/resources'),
    '@givewp/admin': srcPath('Admin'),
    /**
     * Dedupe Emotion packages to prevent multiple instances warning.
     * Required for react-select in WordPress 6.9+ iframe context.
     * @see https://emotion.sh/docs/emotion-11#multiple-instances
     */
    '@emotion/react': path.resolve(__dirname, 'node_modules/@emotion/react'),
    '@emotion/cache': path.resolve(__dirname, 'node_modules/@emotion/cache'),
    // Chosen's CSS names its sprites without a path, which the newer CSS loader no longer resolves.
    'chosen-sprite.png$': path.resolve(__dirname, 'node_modules/chosen-js/chosen-sprite.png'),
    'chosen-sprite@2x.png$': path.resolve(__dirname, 'node_modules/chosen-js/chosen-sprite@2x.png'),
    ...defaultConfig.resolve.alias,
};

/**
 * Entry points
 * @see https://webpack.js.org/concepts/entry-points/
 */
const entry = {
    donationFormBlock: srcPath('DonationForms/Blocks/DonationFormBlock/resources/block.ts'),
    donationFormBlockApp: srcPath('DonationForms/Blocks/DonationFormBlock/resources/app/index.tsx'),
    donationFormApp: srcPath('DonationForms/resources/app/DonationFormApp.tsx'),
    donationFormRegistrars: srcPath('DonationForms/resources/registrars/index.ts'),
    donationFormEmbed: srcPath('DonationForms/resources/embed.ts'),
    donationFormEmbedInside: srcPath('DonationForms/resources/embedInside.ts'),
    donationFormExternalEmbed: srcPath('DonationForms/resources/externalEmbed/index.ts'),
    eventTicketsBlock: srcPath('EventTickets/resources/blocks/index.ts'),
    eventTicketsTemplate: srcPath('EventTickets/resources/templates/index.ts'),
    stripePaymentElementGateway: srcPath(
        'PaymentGateways/Gateways/Stripe/StripePaymentElementGateway/stripePaymentElementGateway.tsx'
    ),
    stripePaymentElementFormBuilder: srcPath(
        'PaymentGateways/Gateways/Stripe/StripePaymentElementGateway/resources/js/index.tsx'
    ),
    testGateway: srcPath('PaymentGateways/Gateways/TestGateway/testGateway.tsx'),
    testOffsiteGateway: srcPath('PaymentGateways/Gateways/TestOffsiteGateway/testOffsiteGateway.tsx'),
    offlineGateway: srcPath('PaymentGateways/Gateways/Offline/resources/offlineGateway.tsx'),
    offlineGatewayFormBuilder: srcPath('PaymentGateways/Gateways/Offline/resources/formBuilder/index.tsx'),
    payPalStandardGateway: srcPath('PaymentGateways/Gateways/PayPalStandard/resources/js/payPalStandardGateway.tsx'),
    payPalCommerceGateway: srcPath('PaymentGateways/Gateways/PayPalCommerce/payPalCommerceGateway.tsx'),
    classicFormDesignCss: srcPath('DonationForms/FormDesigns/ClassicFormDesign/css/main.scss'),
    classicFormDesignJs: srcPath('DonationForms/FormDesigns/ClassicFormDesign/js/main.ts'),
    multiStepFormDesignCss: srcPath('DonationForms/FormDesigns/MultiStepFormDesign/css/main.scss'),
    twoPanelStepsFormLayoutCss: srcPath('DonationForms/FormDesigns/TwoPanelStepsFormLayout/css/main.scss'),
    donationConfirmationReceiptApp: srcPath('DonationForms/resources/receipt/DonationConfirmationReceiptApp.tsx'),
    baseFormDesignCss: srcPath('DonationForms/resources/styles/base.scss'),
    donationFormSkeletonCss: srcPath('DonationForms/resources/styles/skeleton.scss'),
    formBuilderApp: srcPath('FormBuilder/resources/js/form-builder/src/index.tsx'),
    formBuilderRegistrars: srcPath('FormBuilder/resources/js/registrars/index.ts'),
    formTaxonomySettings: srcPath('FormTaxonomies/resources/form-builder/index.tsx'),
    adminBlocks: path.resolve(process.cwd(), 'blocks', 'load.js'),
    campaignDetails: srcPath('Campaigns/resources/admin/campaign-details.tsx'),
    campaignBlocks: srcPath('Campaigns/Blocks/blocks.ts'),
    campaignBlocksLandingPage: srcPath('Campaigns/Blocks/landingPage.ts'),
    campaignDonateButtonBlockApp: srcPath('Campaigns/Blocks/DonateButton/app.tsx'),
    campaignDonationsBlockApp: srcPath('Campaigns/Blocks/CampaignDonations/app.tsx'),
    campaignDonorsBlockApp: srcPath('Campaigns/Blocks/CampaignDonors/app.tsx'),
    campaignStatsBlockApp: srcPath('Campaigns/Blocks/CampaignStats/app.tsx'),
    campaignGoalBlockApp: srcPath('Campaigns/Blocks/CampaignGoal/app.tsx'),
    campaignGridBlock: srcPath('Campaigns/Blocks/CampaignGrid/index.tsx'),
    campaignGridApp: srcPath('Campaigns/Blocks/CampaignGrid/app.tsx'),
    campaignGoalBlock: srcPath('Campaigns/Blocks/CampaignGoal/index.tsx'),
    campaignDonateButtonBlock: srcPath('Campaigns/Blocks/DonateButton/index.tsx'),
    campaignTitleBlock: srcPath('Campaigns/Blocks/CampaignTitle/index.tsx'),
    campaignCoverBlock: srcPath('Campaigns/Blocks/CampaignCover/index.tsx'),
    campaignCommentsBlockApp: srcPath('Campaigns/Blocks/CampaignComments/resources/app.tsx'),
    campaignBlock: srcPath('Campaigns/Blocks/Campaign/index.tsx'),
    campaignBlockApp: srcPath('Campaigns/Blocks/Campaign/app.tsx'),
    campaignFormBlock: srcPath('Campaigns/Blocks/CampaignForm/resources/index.tsx'),
    campaignFormBlockApp: srcPath('Campaigns/Blocks/CampaignForm/resources/app.tsx'),
    campaignPagePostTypeEditor: srcPath('Campaigns/resources/editor/campaign-page-post-type-editor.tsx'),
    campaignWelcomeBannerCss: srcPath('Promotions/Campaigns/resources/css/styles.scss'),
    bfcm2025: srcPath('Promotions/BFCM/resources/index.ts'),
    campaignListTable: srcPath('Campaigns/resources/admin/campaigns-list-table.tsx'),
    donorDetails: srcPath('Donors/resources/admin/donor-details.tsx'),
    donationDetails: srcPath('Donations/resources/admin/donation-details.tsx'),
    subscriptionDetails: srcPath('Subscriptions/resources/admin/subscription-details.tsx'),
    elementorDonationFormWidget: srcPath(
        'ThirdPartySupport/Elementor/Widgets/V2/ElementorDonationFormWidget/resources/widget.jsx'
    ),
    elementorCampaignGoalWidget: srcPath(
        'ThirdPartySupport/Elementor/Widgets/V2/ElementorCampaignGoalWidget/resources/widget.jsx'
    ),
    elementorCampaignGridWidget: srcPath(
        'ThirdPartySupport/Elementor/Widgets/V2/ElementorCampaignGridWidget/resources/widget.jsx'
    ),
    elementorCampaignWidget: srcPath(
        'ThirdPartySupport/Elementor/Widgets/V2/ElementorCampaignWidget/resources/widget.jsx'
    ),
    elementorCampaignCommentsWidget: srcPath(
        'ThirdPartySupport/Elementor/Widgets/V2/ElementorCampaignCommentsWidget/resources/widget.jsx'
    ),
    elementorLegacyGiveFormWidget: srcPath('ThirdPartySupport/Elementor/Widgets/V1/resources/formWidget.jsx'),
    angieMcp: srcPath('MCP/assets/angie.ts'),
    entitiesAdmin: srcPath('API/REST/V3/Entities/resources/entities-admin.ts'),
    entitiesPublic: srcPath('API/REST/V3/Entities/resources/entities-public.ts'),
    ...legacyScriptsEntry,
    ...legacyStyleEntry,
};

/**
 * Plugins
 * @see https://webpack.js.org/concepts/plugins/
 */
const plugins = [
    ...defaultConfig.plugins,
    // copy images and fonts
    new CopyWebpackPlugin({
        patterns: [
            {
                from: assetPath('src/images'),
                to: path.resolve(__dirname, 'build/assets/dist/images'),
            },
            {
                from: assetPath('src/fonts'),
                to: path.resolve(__dirname, 'build/assets/dist/fonts'),
            },
            // intl-tel-input files served from the plugin instead of a CDN (see IntlTelInput.php).
            // `minimized` keeps the production build from minifying them again, so they ship as published.
            {
                from: path.resolve(__dirname, 'node_modules/intl-tel-input/build/js/intlTelInput.min.js'),
                to: path.resolve(__dirname, 'build/assets/dist/js/intl-tel-input/intlTelInput.min.js'),
                toType: 'file',
                info: {minimized: true},
            },
            {
                from: path.resolve(__dirname, 'node_modules/intl-tel-input/build/js/utils.js'),
                to: path.resolve(__dirname, 'build/assets/dist/js/intl-tel-input/utils.js'),
                toType: 'file',
                info: {minimized: true},
            },
            {
                from: path.resolve(__dirname, 'node_modules/intl-tel-input/LICENSE'),
                to: path.resolve(__dirname, 'build/assets/dist/js/intl-tel-input/LICENSE.txt'),
                toType: 'file',
            },
        ],
    }),
    // Generate RTL files
    ...(isProduction ? [new RtlCssPlugin({filename: '[name]-rtl.css'})] : []),
    {
        // Write the design system version to a file
        apply: (compiler) => {
            compiler.hooks.done.tap('WriteDesignSystemVersion', () => {
                // Store the design system version in a file
                const packageJson = require('./node_modules/@givewp/design-system-foundation/package.json');
                const version = packageJson.version;

                const versionFilePath = path.join(__dirname, 'build', 'assets', 'dist', 'css', 'design-system');

                if (!fs.existsSync(versionFilePath)) {
                    fs.mkdirSync(versionFilePath, {recursive: true});
                }

                fs.writeFileSync(path.join(versionFilePath, 'version'), version);
            });
        },
    },
    // DataViews unlocks WordPress's private APIs through its own lock-unlock module. Ours adds what
    // WordPress 7.2 removed. See src/Views/Components/ListTable/dataviewsPolyfill/README.md.
    new webpack.NormalModuleReplacementPlugin(/[\\/]lock-unlock(\.m?js)?$/, (resource) => {
        if (/[\\/]@wordpress[\\/]dataviews[\\/]/.test(resource.context)) {
            resource.request = srcPath('Views/Components/ListTable/dataviewsPolyfill/lockUnlock.ts');
        }
    }),
    // TypeScript type checking
    new ForkTsCheckerWebpackPlugin(),
];

/**
 * Custom config
 */
module.exports = {
    ...defaultConfig,
    // Persist the build cache under .cache/webpack so repeat builds, locally and in CI, only
    // recompile what changed. It lives outside node_modules because `npm ci` deletes node_modules
    // first, and pup's build (.puprc) runs `npm ci` right before `npm run build`, so a cache in
    // there never lives long enough to be used. .cache is git-ignored and kept out of the plugin zip
    // by .distignore. Webpack invalidates entries by content hash, so a stale cache is safe.
    cache: {
        type: 'filesystem',
        cacheDirectory: path.resolve(__dirname, '.cache/webpack'),
        buildDependencies: {
            config: [__filename],
        },
    },
    resolve: {
        ...defaultConfig.resolve,
        alias,
    },
    entry,
    plugins,
    module: {
        ...defaultConfig.module,
        rules: [
            // Keeps the ids of the DataViews copy of the components apart from the WordPress ones.
            {
                test: path.resolve(__dirname, 'node_modules/@wordpress/dataviews/build-wp/index.js'),
                use: [srcPath('Views/Components/ListTable/dataviewsBuild/uniqueInstanceIdsLoader.js')],
            },
            /**
             * `import css from './styles.scss?inline'` yields the compiled CSS as a string instead of an
             * extracted file. The external embed script injects its styles this way because the route
             * that serves it sends one JS file and nothing else.
             */
            ...defaultConfig.module.rules.map((rule) =>
                String(rule.test).includes('sc|sa') ? {...rule, resourceQuery: {not: [/inline/]}} : rule
            ),
            {
                test: /\.(sc|sa)ss$/,
                resourceQuery: /inline/,
                type: 'asset/source',
                use: ['sass-loader'],
            },
        ],
    },
    optimization: {
        ...defaultConfig.optimization,
        splitChunks: {
            ...defaultConfig.optimization.splitChunks,
            cacheGroups: {
                ...defaultConfig.optimization.splitChunks.cacheGroups,
                /**
                 * One shared chunk for the admin list screens: the DataViews engine and the shared
                 * list table components. Registered by hand in PHP as the `givewp-list-table`
                 * handle, because dependency extraction writes asset files for entries only.
                 * Extracted CSS stays with each screen's own stylesheet, so no shared style handle
                 * is needed.
                 */
                listTable: {
                    name: 'givewp-list-table',
                    test: (module) =>
                        module.type !== 'css/mini-extract' &&
                        LIST_TABLE_SHARED_MODULES.test(module.nameForCondition() || ''),
                    chunks: (chunk) => LIST_TABLE_ENTRIES.includes(chunk.name),
                    enforce: true,
                },
                style: {
                    ...defaultConfig.optimization.splitChunks.cacheGroups.style,
                    /**
                     * This was preventing some of our styles from being extracted into their own CSS files.
                     * This is really specific to the purpose of Gutenberg blocks where you want to have a css file for the editor and front-end ("style-[entry].css").
                     * However, we are using this config for various applications and rarely have a use case for splitting up styles.
                     * Preserving this with a new syntax of "frontend.(pc|sc|sa|c)ss" instead of "style.(pc|sc|sa|c)ss" in case we need it in the future.
                     */
                    test: /[\\/]frontend(\.module)?\.(pc|sc|sa|c)ss$/,
                },
            },
        },
    },
};
