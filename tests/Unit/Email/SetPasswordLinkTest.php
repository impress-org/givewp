<?php

namespace Give\Tests\Unit\Email;

use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use Give_Donor_Register_Email;
use WP_User;

/**
 * The {reset_password_link} email tag. The donor registration email carries a link that sets the password, and
 * everything else links to the lost password page.
 *
 * @since 4.21.1.1
 */
class SetPasswordLinkTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The mailer settings before the test: emails change them on the shared mailer.
     *
     * @var array
     */
    private $mailerState = [];

    /**
     * @since 4.21.1.1
     */
    public function setUp(): void
    {
        parent::setUp();

        foreach (['template', 'content_type', 'html', 'headers'] as $property) {
            $reflection = new \ReflectionProperty(get_class(Give()->emails), $property);
            $reflection->setAccessible(true);
            $this->mailerState[$property] = $reflection->getValue(Give()->emails);
        }

        // Headers are cached on the shared mailer, so each test starts from a clean set.
        Give()->emails->__set('headers', null);
    }

    /**
     * @since 4.21.1.1
     */
    public function tearDown(): void
    {
        foreach ($this->mailerState as $property => $value) {
            Give()->emails->__set($property, $value);
        }

        remove_all_filters('give_donor-register_get_email_message');
        remove_all_filters('give_donor-register_get_email_content_type');
        remove_all_filters('allow_password_reset');
        reset_phpmailer_instance();

        parent::tearDown();
    }

    /**
     * @since 4.21.1.1
     */
    public function testRegistrationEmailCarriesALinkThatSetsThePassword()
    {
        $userId = self::factory()->user->create(['user_login' => 'dana+giving@example.org']);

        $message = $this->sendRegistrationEmail($userId);

        $this->assertStringContainsString('>Set your password &raquo;</a>', $message);
        $this->assertWorkingLink($message, $userId);
    }

    /**
     * @since 4.21.1.1
     */
    public function testEveryUseOfTheTagInTheRegistrationEmailHasTheSameWorkingLink()
    {
        $userId = self::factory()->user->create();

        $message = $this->sendRegistrationEmail($userId, '<p>{reset_password_link}</p><p>{reset_password_link}</p>');

        preg_match_all('/href="([^"]*key=[^"]*)"/', $message, $matches);
        $this->assertCount(2, $matches[1], $message);
        $this->assertSame($matches[1][0], $matches[1][1]);
        $this->assertWorkingLink($message, $userId);
    }

    /**
     * @since 4.21.1.1
     */
    public function testPlainTextRegistrationEmailHasAWorkingAddress()
    {
        $userId = self::factory()->user->create(['user_login' => 'dana+giving@example.org']);
        add_filter('give_donor-register_get_email_content_type', static function () {
            return 'text/plain';
        });

        $message = $this->sendRegistrationEmail($userId);

        $this->assertStringContainsString('Set your password: http', $message);
        $this->assertStringNotContainsString('&#038;', $message);
        $this->assertWorkingLink($message, $userId);
    }

    /**
     * @since 4.21.1.1
     */
    public function testAccountThatCannotResetItsPasswordStillGetsTheEmail()
    {
        $userId = self::factory()->user->create();
        add_filter('allow_password_reset', '__return_false');

        $message = $this->sendRegistrationEmail($userId);

        $this->assertStringContainsString('Lost your password?', $message);
        $this->assertStringNotContainsString('key=', $message);
    }

    /**
     * @since 4.21.1.1
     */
    public function testTheTagLinksToTheLostPasswordPageEverywhereElse()
    {
        $userId = self::factory()->user->create();
        $this->sendRegistrationEmail($userId);
        $storedKey = $this->storedKey($userId);

        $output = give_do_email_tags('{reset_password_link}', ['user_id' => $userId]);

        $this->assertStringContainsString(esc_url(wp_lostpassword_url()), $output);
        $this->assertStringContainsString('Lost your password?', $output);
        $this->assertStringNotContainsString('key=', $output);
        $this->assertSame($storedKey, $this->storedKey($userId));
    }

    /**
     * @since 4.21.1.1
     */
    private function sendRegistrationEmail(int $userId, string $template = '{reset_password_link}'): string
    {
        add_filter('give_donor-register_get_email_message', static function () use ($template) {
            return $template;
        });
        reset_phpmailer_instance();

        Give_Donor_Register_Email::get_instance()->setup_email_notification(
            $userId,
            ['email' => get_userdata($userId)->user_email]
        );

        return tests_retrieve_phpmailer_instance()->get_sent()->body;
    }

    /**
     * @since 4.21.1.1
     */
    private function assertWorkingLink(string $message, int $userId)
    {
        $this->assertGreaterThan(0, preg_match('~https?://[^\s"<]*key=[^\s"<]*~', $message, $matches), $message);
        parse_str((string)wp_parse_url(html_entity_decode($matches[0]), PHP_URL_QUERY), $query);

        $user = check_password_reset_key($query['key'], $query['login']);

        $this->assertInstanceOf(WP_User::class, $user);
        $this->assertSame($userId, $user->ID);
    }

    /**
     * @since 4.21.1.1
     */
    private function storedKey(int $userId): string
    {
        clean_user_cache($userId);

        return (string)get_userdata($userId)->user_activation_key;
    }
}
