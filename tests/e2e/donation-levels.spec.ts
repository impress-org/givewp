import {expect, test} from '@wordpress/e2e-test-utils-playwright';
import {createCampaignWithForm} from '@givewp/e2e-utils/campaign';
import {amountBlock, donate, recordedDonation, setLevels} from '@givewp/e2e-utils/donation-level';
import {editForm} from '@givewp/e2e-utils/form';
import {wp} from '@givewp/e2e-utils/wp-cli';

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

            await test.step('The donation is recorded with the default level', async () => {
                expect(recordedDonation(formId)).toBe('0|10.00|USD');
            });
        });

        for (const [amount, levelId] of [
            ['10', '0'],
            ['25', '1'],
            ['50', '2'],
        ]) {
            test(`records level ${levelId} when the donor picks $${amount}`, async ({page}) => {
                await donate(page, formId, (form) => form.getByRole('radio', {name: `$${amount}.00`}).click());

                await test.step(`The donation is recorded as level ${levelId}`, async () => {
                    expect(recordedDonation(formId)).toBe(`${levelId}|${amount}.00|USD`);
                });
            });
        }

        test('records a typed amount as custom', async ({page}) => {
            await donate(page, formId, (form) => form.getByLabel('Enter custom amount').fill('37'));

            await test.step('The donation is recorded as a custom amount', async () => {
                expect(recordedDonation(formId)).toBe('custom|37.00|USD');
            });
        });

        test('records a typed amount that is a level price as that level', async ({page}) => {
            await donate(page, formId, (form) => form.getByLabel('Enter custom amount').fill('25'));

            await test.step('The donation is recorded as the $25 level', async () => {
                expect(recordedDonation(formId)).toBe('1|25.00|USD');
            });
        });

        /*
         * An amount that is a level price was always matched to that level. An amount that is not
         * one is where the submitted level used to be kept.
         */
        test('records an amount that is not a level price as custom', async ({
            page,
        }) => {
            let changed = false;

            await test.step('Make the donate request submit the top level', async () => {
                await page.route(/givewp-route=donate(&|$)/, async (route) => {
                    const body = route.request().postData() ?? '';
                    const edited = body.replace(/(name="levelId"\r\n\r\n)[^\r]*/, (_, field) => `${field}2`);

                    changed = edited !== body;

                    await route.continue({postData: edited});
                });
            });

            await donate(page, formId, (form) => form.getByLabel('Enter custom amount').fill('10.01'));

            await test.step('The donation is recorded as a custom amount', async () => {
                expect(changed, 'the donate request was changed to submit the top level').toBe(true);
                expect(recordedDonation(formId)).toBe('custom|10.01|USD');
            });
        });
    });

    test('two levels with the same price record the one the donor picked', async ({page, requestUtils}) => {
        const {formId} = await createCampaignWithForm(requestUtils);

        await test.step('Give the form two $50 levels', async () => {
            await setLevels(requestUtils, formId, [
                {value: '10', label: 'Bronze', checked: true},
                {value: '50', label: 'Gold'},
                {value: '50', label: 'Memorial'},
            ]);
        });

        await donate(page, formId, (form) => form.getByRole('radio', {name: '$50.00'}).nth(1).click());

        await test.step('The donation is recorded as the second $50 level', async () => {
            expect(recordedDonation(formId)).toBe('2|50.00|USD');
        });
    });

    test('a fixed amount form records no level', async ({page, requestUtils}) => {
        const {formId} = await createCampaignWithForm(requestUtils);

        await test.step('Give the form a fixed $20 amount', async () => {
            await editForm(requestUtils, formId, (form) => {
                Object.assign(amountBlock(form).attributes, {priceOption: 'set', setPrice: 20, customAmount: false});
            });
        });

        await donate(page, formId, async () => {});

        await test.step('The donation is recorded with no level', async () => {
            expect(recordedDonation(formId)).toBe('|20.00|USD');
        });
    });

    /*
     * Tickets are added to the donation after it is created, so the total no longer equals the
     * price of the level the donor picked. Here it equals the price of another level.
     */
    test('a donation with event tickets records the level picked', async ({page, requestUtils}) => {
        const wasEnabled = wp('eval', `echo give_get_option('enable_event_tickets', 'disabled');`);

        try {
            const eventId = await test.step('Turn on event tickets and create an event', async () => {
                /*
                 * Event Tickets registers its migrations only when the feature is on at boot, so the
                 * process that turns it on cannot create the tables. Turn it on in one process; the
                 * next one boots with it on and runs the migrations on init before creating the event.
                 */
                wp('eval', `give_update_option('enable_event_tickets', 'enabled');`);

                return Number(
                    wp(
                        'eval',
                        `$event = \\Give\\EventTickets\\Models\\Event::create([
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
            });

            const {formId} = await createCampaignWithForm(requestUtils);

            await test.step('Give the form three levels and the event tickets', async () => {
                await setLevels(requestUtils, formId, [{value: '10', checked: true}, {value: '25'}, {value: '50'}]);
                await editForm(requestUtils, formId, (form) => {
                    form.blocks[0].innerBlocks.push({
                        name: 'givewp/event-tickets',
                        attributes: {eventId},
                        innerBlocks: [],
                    });
                });
            });

            // $10 and two $20 tickets come to $50, the price of the top level.
            await donate(page, formId, async (form) => {
                const addTicket = form.getByRole('button', {name: 'Increase quantity of Standard'});

                await addTicket.click();
                await addTicket.click();
            });

            await test.step('The donation is recorded as the first level', async () => {
                expect(recordedDonation(formId)).toBe('0|50.00|USD');
            });
        } finally {
            wp('eval', `give_update_option('enable_event_tickets', '${wasEnabled}');`);
        }
    });
});
