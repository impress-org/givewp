import {expect, test} from '@wordpress/e2e-test-utils-playwright';
import {createCampaignWithForm} from './utils/campaign';
import {amountBlock, donate, recordedDonation, setLevels} from './utils/donation-level';
import {editForm} from './utils/form';
import {wp} from './utils/wp-cli';

/**
 * The level a donation is recorded with.
 *
 * The browser sends a level id with the amount, but the server works the level out from the amount
 * and only uses the browser's id to tell two levels with the same price apart. The level is not on
 * the receipt, so each of these donates through the real form and reads the donation back.
 */

test.use({storageState: {cookies: [], origins: []}});

test.describe('V3 donation levels', () => {
    /*
     * Levels with a description are shown before the ones without, so on this form the order the
     * donor sees is not the order of the levels.
     */
    test.describe('a form where only some levels have a description', () => {
        let formId: number;

        test.beforeAll(async ({requestUtils}) => {
            ({formId} = await createCampaignWithForm(requestUtils));

            await setLevels(requestUtils, formId, [
                {value: '10', checked: true},
                {value: '25', label: 'Gold'},
                {value: '50'},
            ]);
        });

        test('records the default level', async ({page}) => {
            await donate(page, formId, async () => {});

            expect(recordedDonation(formId)).toBe('0|10.00|USD');
        });

        for (const [amount, levelId] of [
            ['10', '0'],
            ['25', '1'],
            ['50', '2'],
        ]) {
            test(`records level ${levelId} when the donor picks $${amount}`, async ({page}) => {
                await donate(page, formId, (form) => form.getByRole('radio', {name: `$${amount}.00`}).click());

                expect(recordedDonation(formId)).toBe(`${levelId}|${amount}.00|USD`);
            });
        }

        test('records a typed amount as custom', async ({page}) => {
            await donate(page, formId, (form) => form.getByLabel('Enter custom amount').fill('37'));

            expect(recordedDonation(formId)).toBe('custom|37.00|USD');
        });

        test('records a typed amount that is a level price as that level', async ({page}) => {
            await donate(page, formId, (form) => form.getByLabel('Enter custom amount').fill('25'));

            expect(recordedDonation(formId)).toBe('1|25.00|USD');
        });

        /*
         * An amount that is a level price was always matched to that level. An amount that is not
         * one is where the submitted level used to be kept.
         */
        test('records an amount that is not a level price as custom', async ({
            page,
        }) => {
            let changed = false;

            await page.route(/givewp-route=donate(&|$)/, async (route) => {
                const body = route.request().postData() ?? '';
                const edited = body.replace(/(name="levelId"\r\n\r\n)[^\r]*/, (_, field) => `${field}2`);

                changed = edited !== body;

                await route.continue({postData: edited});
            });

            await donate(page, formId, (form) => form.getByLabel('Enter custom amount').fill('10.01'));

            expect(changed, 'the donate request was changed to submit the top level').toBe(true);
            expect(recordedDonation(formId)).toBe('custom|10.01|USD');
        });
    });

    test('two levels with the same price record the one the donor picked', async ({page, requestUtils}) => {
        const {formId} = await createCampaignWithForm(requestUtils);

        await setLevels(requestUtils, formId, [
            {value: '10', label: 'Bronze', checked: true},
            {value: '50', label: 'Gold'},
            {value: '50', label: 'Memorial'},
        ]);

        await donate(page, formId, (form) => form.getByRole('radio', {name: '$50.00'}).nth(1).click());

        expect(recordedDonation(formId)).toBe('2|50.00|USD');
    });

    test('a fixed amount form records no level', async ({page, requestUtils}) => {
        const {formId} = await createCampaignWithForm(requestUtils);

        await editForm(requestUtils, formId, (form) => {
            Object.assign(amountBlock(form).attributes, {priceOption: 'set', setPrice: 20, customAmount: false});
        });

        await donate(page, formId, async () => {});

        expect(recordedDonation(formId)).toBe('|20.00|USD');
    });

    /*
     * Tickets are added to the donation after it is created, so the total no longer equals the
     * price of the level the donor picked. Here it equals the price of another level.
     */
    test('a donation with event tickets records the level picked', async ({page, requestUtils}) => {
        const wasEnabled = wp('eval', `echo give_get_option('enable_event_tickets', 'disabled');`);

        try {
            /*
             * The migration runner returns without doing anything while another request holds its
             * lock, and every request runs migrations, so a request already in flight when the
             * feature turns on can be the one creating the Event Tickets tables. Wait for them
             * rather than creating the event against tables that are not there yet.
             */
            const eventId = Number(
                wp(
                    'eval',
                    `give_update_option('enable_event_tickets', 'enabled');
                    global $wpdb;
                    for ($attempt = 0; $attempt < 30; $attempt++) {
                        give(\\Give\\Framework\\Migrations\\MigrationsRunner::class)->run();
                        if ($wpdb->get_var("SHOW TABLES LIKE '{$wpdb->prefix}give_events'")) {
                            break;
                        }
                        sleep(1);
                    }
                    $event = \\Give\\EventTickets\\Models\\Event::create([
                        'title' => 'Gala',
                        'description' => '',
                        'startDateTime' => new DateTime('+30 days'),
                        'endDateTime' => new DateTime('+31 days'),
                    ]);
                    \\Give\\EventTickets\\Models\\EventTicketType::create([
                        'eventId' => $event->id,
                        'title' => 'Standard',
                        'description' => '',
                        'price' => new \\Give\\Framework\\Support\\ValueObjects\\Money(2000, 'USD'),
                        'capacity' => 100,
                    ]);
                    echo $event->id;`
                )
            );

            const {formId} = await createCampaignWithForm(requestUtils);

            await setLevels(requestUtils, formId, [{value: '10', checked: true}, {value: '25'}, {value: '50'}]);
            await editForm(requestUtils, formId, (form) => {
                form.blocks[0].innerBlocks.push({name: 'givewp/event-tickets', attributes: {eventId}, innerBlocks: []});
            });

            // $10 and two $20 tickets come to $50, the price of the top level.
            await donate(page, formId, async (form) => {
                const addTicket = form.getByRole('button', {name: 'Increase quantity of Standard'});

                await addTicket.click();
                await addTicket.click();
            });

            expect(recordedDonation(formId)).toBe('0|50.00|USD');
        } finally {
            wp('eval', `give_update_option('enable_event_tickets', '${wasEnabled}');`);
        }
    });
});
