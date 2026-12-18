<?php

namespace Give\Tests\Unit\Email;

use Give\Tests\TestCase;
use Give\Tests\TestTraits\RefreshDatabase;
use Give_Donor_Register_Email;
use Give_Email_Notifications;

/**
 * The {reset_password_link} email tag: real emails carry a working link, previews and test emails a sample one.
 *
 * @since TBD
 */
class ResetPasswordLinkTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The mailer settings before the test: emails change them on the shared mailer.
     *
     * @var array
     */
    private $mailerState = [];

    /**
     * @var string[] Messages handed to wp_mail() during the test.
     */
    private $sentMessages = [];

    /**
     * @var array The cached preview tag values before the test: the email instance is shared.
     */
    private $previewValues = [];

    /**
     * @since TBD
     */
    public function setUp(): void
    {
        parent::setUp();

        foreach (['template', 'content_type', 'html'] as $property) {
            $reflection = new \ReflectionProperty(get_class(Give()->emails), $property);
            $reflection->setAccessible(true);
            $this->mailerState[$property] = $reflection->getValue(Give()->emails);
        }

        $email = Give_Donor_Register_Email::get_instance();
        $this->previewValues = $email->config['preview_email_tags_values'];
        $email->config['preview_email_tags_values'] = [];

        $this->sentMessages = [];
        add_filter('pre_wp_mail', function ($return, $atts) {
            $this->sentMessages[] = $atts['message'];

            return true;
        }, 10, 2);
    }

    /**
     * @since TBD
     */
    public function tearDown(): void
    {
        foreach ($this->mailerState as $property => $value) {
            Give()->emails->__set($property, $value);
        }

        Give_Donor_Register_Email::get_instance()->config['preview_email_tags_values'] = $this->previewValues;

        remove_all_filters('pre_wp_mail');
        remove_all_filters('give_email_tag_reset_password_link');
        remove_all_filters('give_donor-register_get_email_message');

        parent::tearDown();
    }

    /**
     * @since TBD
     */
    public function testPreviewTemplateTagsShowASampleLinkAndCreateNoKey()
    {
        $userId = self::factory()->user->create();
        wp_set_current_user($userId);

        $message = Give_Donor_Register_Email::get_instance()->preview_email_template_tags('{reset_password_link}');

        $this->assertSampleLink($message);
        $this->assertSame('', $this->storedKey($userId));
    }

    /**
     * @since TBD
     */
    public function testPreviewMessageShowsASampleLinkAndCreatesNoKey()
    {
        $userId = self::factory()->user->create();

        $message = Give_Email_Notifications::get_instance()->email_preview_message(
            '{reset_password_link}',
            ['user_id' => $userId, 'payment_id' => 0]
        );

        $this->assertSampleLink($message);
        $this->assertSame('', $this->storedKey($userId));
    }

    /**
     * @since TBD
     */
    public function testTestEmailCarriesASampleLinkAndCreatesNoKey()
    {
        $userId = self::factory()->user->create();
        wp_set_current_user($userId);
        add_filter('give_donor-register_get_email_message', static function () {
            return '{reset_password_link}';
        });

        Give_Donor_Register_Email::get_instance()->send_preview_email();

        $this->assertCount(1, $this->sentMessages);
        $this->assertSampleLink($this->sentMessages[0]);
        $this->assertSame('', $this->storedKey($userId));
    }

    /**
     * A filter callback may build a working link of its own, so previews do not run it.
     *
     * @since TBD
     */
    public function testPreviewDoesNotRunTheTagFilter()
    {
        add_filter('give_email_tag_reset_password_link', static function () {
            return 'filtered';
        });

        $message = give_email_tag_reset_password_link(['email_preview' => true], 0);

        $this->assertSampleLink($message);
    }

    /**
     * @since TBD
     */
    public function testRealEmailCarriesAWorkingLink()
    {
        $userId = self::factory()->user->create(['user_email' => 'donor@example.org']);
        add_filter('give_donor-register_get_email_message', static function () {
            return '{reset_password_link}';
        });

        Give_Donor_Register_Email::get_instance()->setup_email_notification($userId, ['email' => 'donor@example.org']);

        $this->assertCount(1, $this->sentMessages);
        $this->assertWorkingLink($this->sentMessages[0], $userId);
    }

    /**
     * Add-ons call give_do_email_tags() directly, with only the ID they need.
     *
     * @since TBD
     */
    public function testTagRenderedDirectlyCarriesAWorkingLink()
    {
        $userId = self::factory()->user->create();

        $message = give_do_email_tags('{reset_password_link}', ['user_id' => $userId]);

        $this->assertWorkingLink($message, $userId);
    }

    /**
     * @since TBD
     */
    private function assertSampleLink(string $message)
    {
        $this->assertStringContainsString('key=sample-key', $message);
        $this->assertStringContainsString('login=sample-user', $message);
    }

    /**
     * @since TBD
     */
    private function assertWorkingLink(string $message, int $userId)
    {
        $this->assertSame(1, preg_match('/[?&;]key=([A-Za-z0-9]+)/', $message, $matches));

        $user = check_password_reset_key($matches[1], get_userdata($userId)->user_login);

        $this->assertInstanceOf(\WP_User::class, $user);
        $this->assertSame($userId, $user->ID);
    }

    /**
     * @since TBD
     */
    private function storedKey(int $userId): string
    {
        clean_user_cache($userId);

        return (string)get_userdata($userId)->user_activation_key;
    }
}
