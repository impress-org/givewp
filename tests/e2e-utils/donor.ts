import {randomBytes} from 'crypto';
import {wp} from './wp-cli';

/**
 * A name and email no earlier run has used, so a search for them finds this run's records alone.
 *
 * The unique part of the name is letters, because v2 forms refuse a name with digits in it.
 *
 * @since 4.21.1
 */
export function uniquePerson(firstName = 'E2E'): {firstName: string; lastName: string; email: string} {
    const id = `${Date.now()}${Math.floor(Math.random() * 1000)}`;
    const letters = id.replace(/\d/g, (digit) => 'abcdefghij'[Number(digit)]);

    return {
        firstName,
        lastName: `Person ${letters}`,
        email: `${firstName.toLowerCase().replace(/[^a-z0-9]+/g, '-')}-${id}@example.test`,
    };
}

export type DonorAccount = {
    userId: number;
    donorId: number;
    username: string;
    password: string;
    email: string;
};

/**
 * Creates a WordPress user with a donor profile attached and returns what a spec needs to log in as it.
 *
 * The donor dashboard only treats a visitor as signed in when their WordPress user owns a donor, and
 * no REST route links the two, so this goes through the model over WP-CLI like `createDonation` does.
 *
 * `donorEmail` defaults to the WordPress user's email. Pass a different address to cover the case
 * where the donor record and the account were given separate emails.
 */
export function createDonorAccount(donorEmail?: string): DonorAccount {
    const username = `donor${Date.now()}${randomBytes(2).toString('hex')}`;
    const password = randomBytes(12).toString('hex');
    const email = donorEmail ?? `${username}@example.test`;

    const ids = wp(
        'eval',
        `$userId = wp_insert_user([
            'user_login' => '${username}', 'user_pass' => '${password}',
            'user_email' => '${username}@example.test', 'role' => 'give_donor',
            'first_name' => 'Dana', 'last_name' => 'Donor',
        ]);
        if (is_wp_error($userId)) {
            WP_CLI::error($userId->get_error_message());
        }
        $donor = \\Give\\Donors\\Models\\Donor::create([
            'name' => 'Dana Donor', 'firstName' => 'Dana', 'lastName' => 'Donor',
            'email' => '${email}', 'userId' => $userId,
        ]);
        echo $userId . ',' . $donor->id;`
    );

    const [userId, donorId] = ids.split(',').map(Number);

    return {userId, donorId, username, password, email};
}

/**
 * Removes the user and donor `createDonorAccount` made, so reruns do not pile donors into the list tables.
 */
export function deleteDonorAccount(account: DonorAccount): void {
    wp(
        'eval',
        `require_once ABSPATH . 'wp-admin/includes/user.php';
        $donor = \\Give\\Donors\\Models\\Donor::find(${account.donorId});
        if ($donor) {
            $donor->delete();
        }
        wp_delete_user(${account.userId});`
    );
}
