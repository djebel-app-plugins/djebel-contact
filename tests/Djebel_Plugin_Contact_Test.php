<?php
/**
 * Unit tests for Djebel_Plugin_Contact. The shared test runner has loaded the framework and the
 * plugin by the time this runs.
 */

use PHPUnit\Framework\TestCase;

class Djebel_Plugin_Contact_Test extends TestCase
{
    private $old_post = [];
    private $old_server = [];
    private $original_options = [];
    private $last_ctx = [];
    private $to_email_calls = 0;
    private $sent_messages = [];
    private $heard_actions = [];

    protected function setUp(): void
    {
        $this->old_post = $_POST;
        $this->old_server = $_SERVER;

        $options_obj = Dj_App_Options::getInstance();
        $this->original_options = $options_obj->getAll();

        // On for every test, so no email can leave one
        Dj_App_Hooks::addFilter('app.core.lib.mailer.filter.transports', [$this, 'filterTransportsToRefuse']);
    }

    protected function tearDown(): void
    {
        $_POST = $this->old_post;
        $_SERVER = $this->old_server;

        $options_obj = Dj_App_Options::getInstance();
        $options_obj->setData($this->original_options);

        $req_obj = Dj_App_Request::getInstance();
        $req_obj->set('djebel_plugin_contact_email', '');
        $req_obj->set('djebel_plugin_contact_message', '');
        $req_obj->set('first_name_999', '');

        $is_transport_removed = Dj_App_Hooks::removeFilter('app.core.lib.mailer.filter.transports', [$this, 'filterTransportsToRefuse']);
        $this->assertTrue($is_transport_removed, 'the test transport came off');
    }

    /**
     * The form's HTML for one request.
     *
     * @param array $params message, email, request_method (GET when left out)
     * @return string
     */
    private function renderForm($params = [])
    {
        $message = empty($params['message']) ? '' : $params['message'];
        $email = empty($params['email']) ? '' : $params['email'];
        $request_method = empty($params['request_method']) ? 'GET' : $params['request_method'];

        $_SERVER['REQUEST_METHOD'] = $request_method;

        if ($request_method == 'POST') {
            $_POST = [
                'djebel_plugin_contact_email' => $email,
                'djebel_plugin_contact_message' => $message,
            ];
        }

        $req_obj = Dj_App_Request::getInstance();
        $req_obj->set('djebel_plugin_contact_email', $email);
        $req_obj->set('djebel_plugin_contact_message', $message);

        $plugin_obj = Djebel_Plugin_Contact::getInstance();

        ob_start();
        $plugin_obj->renderForm();
        $form_html = ob_get_clean();

        return $form_html;
    }

    /**
     * The text a visitor finds in the message box. A browser drops one line break right after the
     * opening tag, so this does too.
     *
     * @param array $params message, email, request_method (GET when left out)
     * @return string
     */
    private function readMessageBox($params = [])
    {
        $form_html = $this->renderForm($params);

        // Group 1 is everything between the opening tag's > and the closing tag
        $is_found = preg_match('#<textarea[^>]*>(.*?)</textarea>#s', $form_html, $matches);
        $this->assertNotEmpty($is_found, 'The form has no message box');

        $box_text = $matches[1];

        if (strpos($box_text, "\n") === 0) {
            $box_text = substr($box_text, 1);
        }

        $box_text = html_entity_decode($box_text, ENT_QUOTES, 'UTF-8');

        return $box_text;
    }

    public function testPrefilledMessageKeepsItsLineBreaks(): void
    {
        $box_text = $this->readMessageBox([ 'message' => '__DJ_NL____DJ_NL____DJ_NL__My app 1.0.1__DJ_NL__Ubuntu 22.04', ]);

        $this->assertSame("\n\n\nMy app 1.0.1\nUbuntu 22.04", $box_text);
    }

    public function testPrefilledMessageInCyrillic(): void
    {
        $box_text = $this->readMessageBox([ 'message' => '__DJ_NL__Здравейте__DJ_NL__Поздрави', ]);

        $this->assertSame("\nЗдравейте\nПоздрави", $box_text);
    }

    public function testPrefilledMessageWithoutMarkers(): void
    {
        $box_text = $this->readMessageBox([ 'message' => "First line\nSecond line", ]);

        $this->assertSame("First line\nSecond line", $box_text);
    }

    public function testFormWithoutPrefillIsEmpty(): void
    {
        $box_text = $this->readMessageBox();

        $this->assertEmpty($box_text);
    }

    public function testPrefilledMessageStaysText(): void
    {
        $message = '__DJ_NL__</textarea><script>alert(1)</script>';
        $box_text = $this->readMessageBox([ 'message' => $message, ]);

        $this->assertSame("\n</textarea><script>alert(1)</script>", $box_text);
    }

    public function testPrefillWithListIsEmpty(): void
    {
        $box_text = $this->readMessageBox([ 'message' => [ '__DJ_NL__x', ], ]);

        $this->assertEmpty($box_text);
    }

    /**
     * Pins that each text lands escaped: a quote can't close the attribute it sits in, and markup in
     * the visible texts shows as typed.
     */
    public function testFormEscapesEveryText(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';

        $req_obj = Dj_App_Request::getInstance();
        $req_obj->set('djebel_plugin_contact_email', '"><script>alert(1)</script>');

        $form_params = [
            'title' => '<b>title</b>',
            'cta_text' => '<b>cta</b>',
            'email_placeholder' => 'email" onfocus="alert(1)',
            'message_placeholder' => 'message" onfocus="alert(1)',
            'submit_text' => '<b>submit</b>',
            'render_agree' => 1,
            'agree_text' => '<b>agree</b>',
        ];

        $plugin_obj = Djebel_Plugin_Contact::getInstance();

        ob_start();
        $plugin_obj->renderForm($form_params);
        $form_html = ob_get_clean();

        $this->assertStringContainsString('value="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"', $form_html);
        $this->assertStringContainsString('placeholder="email&quot; onfocus=&quot;alert(1)"', $form_html);
        $this->assertStringContainsString('placeholder="message&quot; onfocus=&quot;alert(1)"', $form_html);
        $this->assertStringContainsString('&lt;b&gt;title&lt;/b&gt;', $form_html);
        $this->assertStringContainsString('&lt;b&gt;cta&lt;/b&gt;', $form_html);
        $this->assertStringContainsString('&lt;b&gt;submit&lt;/b&gt;', $form_html);
        $this->assertStringContainsString('&lt;b&gt;agree&lt;/b&gt;', $form_html);
        $this->assertStringNotContainsString('<script>', $form_html);
        $this->assertStringNotContainsString('<b>', $form_html);
    }

    /**
     * Stands in for a site behind a proxy, which supplies the visitor's address.
     * @param string $user_ip
     * @return string
     */
    public static function filterUserIp($user_ip)
    {
        return '203.0.113.7';
    }

    /**
     * Stops a message before it is sent, so no email leaves a test. The form shows the refusal's
     * text, which names the address the message recorded.
     * @param array $data
     * @throws Dj_App_Exception
     */
    public static function filterContactData($data)
    {
        throw new Dj_App_Exception("recorded ip: {$data['ip']}");
    }

    /**
     * Pins that a message records the visitor's address, not the one of the proxy in front.
     */
    public function testSentMessageRecordsTheVisitorIp(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REMOTE_ADDR'] = '10.0.0.1';

        $_POST = [
            'djebel_plugin_contact_email' => 'visitor@example.com',
            'djebel_plugin_contact_message' => 'Hello',
        ];

        $req_obj = Dj_App_Request::getInstance();
        $req_obj->set('djebel_plugin_contact_email', 'visitor@example.com');
        $req_obj->set('djebel_plugin_contact_message', 'Hello');

        $plugin_obj = Djebel_Plugin_Contact::getInstance();

        Dj_App_Hooks::addFilter('app.core.request.user_ip', ['Djebel_Plugin_Contact_Test', 'filterUserIp']);
        Dj_App_Hooks::addFilter('app.plugin.contact.data', ['Djebel_Plugin_Contact_Test', 'filterContactData']);

        try {
            ob_start();
            $plugin_obj->renderForm();
        } finally {
            $form_html = ob_get_clean();
            $is_ip_removed = Dj_App_Hooks::removeFilter('app.core.request.user_ip', ['Djebel_Plugin_Contact_Test', 'filterUserIp']);
            $is_data_removed = Dj_App_Hooks::removeFilter('app.plugin.contact.data', ['Djebel_Plugin_Contact_Test', 'filterContactData']);
        }

        $this->assertTrue($is_ip_removed, 'the address listener came off');
        $this->assertTrue($is_data_removed, 'the data listener came off');
        $this->assertStringContainsString('recorded ip: 203.0.113.7', $form_html);
    }

    /**
     * A refused message comes back for another try, and it has to read the way it was typed.
     */
    public function testRefusedMessageComesBackAsTyped(): void
    {
        $message_params = [
            'message' => "Does it run on Ubuntu?\nThanks",
            'email' => 'not-an-email',
            'request_method' => 'POST',
        ];

        $box_text = $this->readMessageBox($message_params);

        $this->assertSame("Does it run on Ubuntu?\nThanks", $box_text);
    }

    /**
     * Pins that the marker is a line break in a posted message too, so an app can post its message
     * the same way it builds a link.
     */
    public function testPostedMessageTurnsTheMarkerIntoALineBreak(): void
    {
        $message_params = [
            'message' => 'Hello__DJ_NL__My app 1.0.1',
            'email' => 'not-an-email',
            'request_method' => 'POST',
        ];

        $box_text = $this->readMessageBox($message_params);

        $this->assertSame("Hello\nMy app 1.0.1", $box_text);
    }

    /**
     * Pins that a sent message leaves an empty form, and that a bot caught by the hidden field reads
     * the very same page, so nothing tells it that it was caught.
     */
    public function testBotReadsTheSamePageAsAPerson(): void
    {
        $has_mailer = Dj_App_Hooks::hasAction('app.plugin.contact.message_processed');
        $this->assertFalse($has_mailer, 'a listener here could send a real email');

        $message_params = [
            'message' => 'Hello from the form',
            'email' => 'visitor@example.com',
            'request_method' => 'POST',
        ];

        $person_html = $this->renderForm($message_params);

        $this->assertStringContainsString('Message sent successfully!', $person_html);
        $this->assertStringNotContainsString('visitor@example.com', $person_html);
        $this->assertStringNotContainsString('Hello from the form', $person_html);

        $req_obj = Dj_App_Request::getInstance();
        $req_obj->set('first_name_999', 'bot');

        $plugin_obj = Djebel_Plugin_Contact::getInstance();

        Dj_App_Hooks::addAction('app.plugin.contact.validate_data', [$plugin_obj, 'validateHoneypot']);
        Dj_App_Hooks::addFilter('app.plugin.contact.data', ['Djebel_Plugin_Contact_Test', 'filterContactData']);

        try {
            $bot_html = $this->renderForm($message_params);
        } finally {
            $is_honeypot_removed = Dj_App_Hooks::removeAction('app.plugin.contact.validate_data', [$plugin_obj, 'validateHoneypot']);
            $is_data_removed = Dj_App_Hooks::removeFilter('app.plugin.contact.data', ['Djebel_Plugin_Contact_Test', 'filterContactData']);
        }

        $this->assertTrue($is_honeypot_removed, 'the honeypot listener came off');
        $this->assertTrue($is_data_removed, 'the data listener came off');

        // A bot's message that got as far as being recorded would show that listener's text instead
        $this->assertSame($person_html, $bot_html);
    }

    /**
     * Stands in for a listener that forgets to return.
     */
    public function filterForgetsReturn($val, $ctx = [])
    {
        return null;
    }

    public function recordCtx($ctx = [])
    {
        $this->last_ctx = $ctx;
    }

    public function filterHoneypotFieldsRenamed($honeypot_fields)
    {
        $honeypot_fields = [
            'trap_field' => 'website_url',
            'marker_field' => 'company_name',
            'marker_value' => 'acme',
        ];

        return $honeypot_fields;
    }

    public function filterHoneypotFieldsOnAFormField($honeypot_fields)
    {
        $honeypot_fields['trap_field'] = 'djebel_plugin_contact_email';

        return $honeypot_fields;
    }

    public function filterHoneypotFieldsAlike($honeypot_fields)
    {
        $honeypot_fields['marker_field'] = $honeypot_fields['trap_field'];

        return $honeypot_fields;
    }

    /**
     * Pins that a site's filter renames the hidden fields that catch bots: they print under the new
     * names, and the old trap name is no longer the one checked.
     */
    public function testHoneypotFieldsTakeTheNamesAFilterGives(): void
    {
        $plugin_obj = Djebel_Plugin_Contact::getInstance();
        $req_obj = Dj_App_Request::getInstance();
        $req_obj->set('first_name_999', 'bot');

        Dj_App_Hooks::addFilter('app.plugin.contact.honeypot_fields', [$this, 'filterHoneypotFieldsRenamed']);
        ob_start();

        try {
            $plugin_obj->renderHoneypot();
            $plugin_obj->validateHoneypot();
        } finally {
            $honeypot_html = ob_get_clean();
            $is_removed = Dj_App_Hooks::removeFilter('app.plugin.contact.honeypot_fields', [$this, 'filterHoneypotFieldsRenamed']);
        }

        $this->assertTrue($is_removed, 'the honeypot fields listener came off');
        $this->assertStringContainsString('name="website_url"', $honeypot_html);
        $this->assertStringContainsString('name="company_name"', $honeypot_html);
        $this->assertStringContainsString('value="acme"', $honeypot_html);
        $this->assertStringNotContainsString('first_name_999', $honeypot_html);
    }

    /**
     * Pins that a bot filling the renamed trap is caught.
     */
    public function testHoneypotCatchesTheRenamedTrap(): void
    {
        $plugin_obj = Djebel_Plugin_Contact::getInstance();
        $req_obj = Dj_App_Request::getInstance();
        $req_obj->set('website_url', 'bot');

        Dj_App_Hooks::addFilter('app.plugin.contact.honeypot_fields', [$this, 'filterHoneypotFieldsRenamed']);
        $this->expectException(Djebel_Plugin_Contact_Honeypot_Exception::class);

        try {
            $plugin_obj->validateHoneypot();
        } finally {
            $req_obj->set('website_url', '');
            $is_removed = Dj_App_Hooks::removeFilter('app.plugin.contact.honeypot_fields', [$this, 'filterHoneypotFieldsRenamed']);
            $this->assertTrue($is_removed, 'the honeypot fields listener came off');
        }
    }

    /**
     * Pins that the hidden fields keep their names when a filter's names would catch a person: a trap
     * named like one of the form's own fields, or a trap and a marker named alike.
     */
    public function testHoneypotFieldsRefuseNamesThatCatchPeople(): void
    {
        $plugin_obj = Djebel_Plugin_Contact::getInstance();

        Dj_App_Hooks::addFilter('app.plugin.contact.honeypot_fields', [$this, 'filterHoneypotFieldsOnAFormField']);

        try {
            $form_field_names = $plugin_obj->getHoneypotFields();
        } finally {
            $is_form_field_removed = Dj_App_Hooks::removeFilter('app.plugin.contact.honeypot_fields', [$this, 'filterHoneypotFieldsOnAFormField']);
        }

        $this->assertTrue($is_form_field_removed, 'the form field listener came off');
        $this->assertSame(Djebel_Plugin_Contact::HONEYPOT_FIELDS, $form_field_names);

        Dj_App_Hooks::addFilter('app.plugin.contact.honeypot_fields', [$this, 'filterHoneypotFieldsAlike']);

        try {
            $alike_names = $plugin_obj->getHoneypotFields();
        } finally {
            $is_alike_removed = Dj_App_Hooks::removeFilter('app.plugin.contact.honeypot_fields', [$this, 'filterHoneypotFieldsAlike']);
        }

        $this->assertTrue($is_alike_removed, 'the alike names listener came off');
        $this->assertSame(Djebel_Plugin_Contact::HONEYPOT_FIELDS, $alike_names);
    }

    /**
     * Pins that a listener on the message's fields that forgets its return leaves them as they were,
     * so whatever stores or sends the message still gets them.
     */
    public function testMessageKeepsItsFieldsWhenTheDataListenerForgetsItsReturn(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'POST';

        $_POST = [
            'djebel_plugin_contact_email' => 'visitor@example.com',
            'djebel_plugin_contact_message' => 'Hello',
        ];

        $req_obj = Dj_App_Request::getInstance();
        $req_obj->set('djebel_plugin_contact_email', 'visitor@example.com');
        $req_obj->set('djebel_plugin_contact_message', 'Hello');

        $plugin_obj = Djebel_Plugin_Contact::getInstance();

        Dj_App_Hooks::addFilter('app.plugin.contact.data', [$this, 'filterForgetsReturn']);
        Dj_App_Hooks::addAction('app.plugin.contact.message_processed', [$this, 'recordCtx']);

        try {
            ob_start();
            $plugin_obj->renderForm();
        } finally {
            $form_html = ob_get_clean();
            $is_data_removed = Dj_App_Hooks::removeFilter('app.plugin.contact.data', [$this, 'filterForgetsReturn']);
            $is_record_removed = Dj_App_Hooks::removeAction('app.plugin.contact.message_processed', [$this, 'recordCtx']);
        }

        $this->assertTrue($is_data_removed, 'the data listener came off');
        $this->assertTrue($is_record_removed, 'the recording listener came off');
        $this->assertStringContainsString('Message sent successfully!', $form_html);
        $this->assertSame('visitor@example.com', $this->last_ctx['data']['email']);
    }

    public function filterSendNotificationOff($send_notification, $ctx = [])
    {
        $send_notification = 'off';

        return $send_notification;
    }

    public function filterCountToEmail($to_email, $ctx = [])
    {
        $this->to_email_calls++;

        return $to_email;
    }

    /**
     * Pins that a site's filter can keep the owner's email from being sent: it is never built.
     */
    public function testNotificationIsSkippedWhenAFilterSaysOff(): void
    {
        $plugin_obj = Djebel_Plugin_Contact::getInstance();

        $message_ctx = [
            'email' => 'visitor@example.com',
            'message' => 'Hello',
        ];

        Dj_App_Hooks::addFilter('app.plugin.contact.send_notification', [$this, 'filterSendNotificationOff']);
        Dj_App_Hooks::addFilter('app.plugin.contact.to_email', [$this, 'filterCountToEmail']);

        try {
            $plugin_obj->sendEmailNotification($message_ctx);
        } finally {
            $is_off_removed = Dj_App_Hooks::removeFilter('app.plugin.contact.send_notification', [$this, 'filterSendNotificationOff']);
            $is_count_removed = Dj_App_Hooks::removeFilter('app.plugin.contact.to_email', [$this, 'filterCountToEmail']);
        }

        $this->assertTrue($is_off_removed, 'the send notification listener came off');
        $this->assertTrue($is_count_removed, 'the counting listener came off');
        $this->assertSame(0, $this->to_email_calls);
    }

    /**
     * Puts the host's mailer, which the lib uses when a site sets no provider, in this class's hands.
     */
    public function filterTransportsToRefuse($transports)
    {
        $transports['mail'] = [$this, 'refuseMessage'];

        return $transports;
    }

    public function filterTransportsToTake($transports)
    {
        $transports['mail'] = [$this, 'takeMessage'];

        return $transports;
    }

    public function refuseMessage($ctx = [])
    {
        $res_obj = new Dj_App_Result();
        $res_obj->msg('550 the test server refused it');

        $this->sent_messages[] = $ctx['message'];

        return $res_obj;
    }

    public function takeMessage($ctx = [])
    {
        $res_obj = new Dj_App_Result();
        $res_obj->status(true);

        $this->sent_messages[] = $ctx['message'];

        return $res_obj;
    }

    /**
     * Loads the mailer lib from the site this plugin sits in.
     */
    private function loadMailerLib()
    {
        $lib_dir = dirname(__DIR__, 3) . '/lib';

        $lib_params = [
            'dir' => $lib_dir,
        ];

        $lib_res_obj = Dj_App_Lib::loadLib(Djebel_Plugin_Contact::MAILER_LIB_ID, $lib_params);
        $this->assertTrue($lib_res_obj->loaded, "no mailer lib in {$lib_dir}");
    }

    /**
     * Gives the plugin real addresses, so a send gets as far as the transport.
     * @return string the recipient the plugin now reads
     */
    private function setMailOptions()
    {
        $options_obj = Dj_App_Options::getInstance();
        $mail_options = $options_obj->parseBuffer("[plugins]\ndjebel-plugin-contact.to_email = owner@example.com\ndjebel-plugin-contact.from_email = site@example.com\ndjebel-plugin-contact.from_name = Example\n");
        $options_obj->setData($mail_options);
        $to_email = $options_obj->get('plugins.djebel-plugin-contact.to_email');

        return $to_email;
    }

    /**
     * Pins that a site's listener hears how the owner's email went, with the message and the send's
     * result, before the failure is thrown.
     */
    public function testNotificationHandledCarriesTheSendResult(): void
    {
        $this->loadMailerLib();
        $to_email = $this->setMailOptions();
        $this->assertSame('owner@example.com', $to_email);

        $plugin_obj = Djebel_Plugin_Contact::getInstance();

        $message_ctx = [
            'email' => 'visitor@example.com',
            'message' => 'Hello',
        ];

        $error_code = '';

        Dj_App_Hooks::addAction('app.plugin.contact.notification_handled', [$this, 'recordCtx']);

        try {
            $plugin_obj->sendEmailNotification($message_ctx);
        } catch (Dj_App_Exception $e) {
            $error_code = $e->getErrorCode();
        } finally {
            $is_record_removed = Dj_App_Hooks::removeAction('app.plugin.contact.notification_handled', [$this, 'recordCtx']);
        }

        $this->assertTrue($is_record_removed, 'the recording listener came off');
        $this->assertSame('app.plugin.contact.email_not_sent', $error_code);
        $this->assertSame('visitor@example.com', $this->last_ctx['email']);
        $this->assertInstanceOf(Dj_App_Result::class, $this->last_ctx['res_obj']);
        $this->assertTrue($this->last_ctx['res_obj']->isError(), 'no email can leave a test');
        $this->assertCount(1, $this->last_ctx['res_obj']->attempts);
    }

    /**
     * Pins that listeners on the email's addresses that forget their return leave the plugin's own
     * values: the email is built with them and gets as far as the transport.
     */
    public function testEmailKeepsItsSettingsWhenListenersForgetTheirReturn(): void
    {
        $this->loadMailerLib();
        $to_email = $this->setMailOptions();
        $this->assertSame('owner@example.com', $to_email);

        $plugin_obj = Djebel_Plugin_Contact::getInstance();

        $forgetful_hooks = [
            'app.plugin.contact.to_email',
            'app.plugin.contact.from_email',
            'app.plugin.contact.from_name',
            'app.plugin.contact.reply_to',
        ];

        foreach ($forgetful_hooks as $hook_name) {
            Dj_App_Hooks::addFilter($hook_name, [$this, 'filterForgetsReturn']);
        }

        try {
            $email_res_obj = $plugin_obj->sendEmail('visitor@example.com', 'Hello');
        } finally {
            $removed_hooks = [];

            foreach ($forgetful_hooks as $hook_name) {
                $removed_hooks[$hook_name] = Dj_App_Hooks::removeFilter($hook_name, [$this, 'filterForgetsReturn']);
            }
        }

        foreach ($removed_hooks as $hook_name => $is_removed) {
            $this->assertTrue($is_removed, "the listener on {$hook_name} came off");
        }

        $this->assertTrue($email_res_obj->isError(), 'no email can leave a test');
        $this->assertCount(1, $this->sent_messages);

        $sent_message = $this->sent_messages[0];
        $to_addresses = array_column($sent_message['to'], 'email');

        $this->assertSame([ 'owner@example.com', ], $to_addresses);
        $this->assertSame('site@example.com', $sent_message['from']);
        $this->assertSame('Example', $sent_message['from_name']);
        $this->assertSame('visitor@example.com', $sent_message['reply_to']);
    }

    /**
     * Pins that a site that sets no sender for the form leaves the email's sender to the mailer lib,
     * whose own setting an address passed here would hide.
     */
    public function testSenderIsLeftToTheLibWhenTheFormSetsNone(): void
    {
        $this->loadMailerLib();

        $options_obj = Dj_App_Options::getInstance();
        $mail_options = $options_obj->parseBuffer("[plugins]\ndjebel-plugin-contact.to_email = owner@example.com\n");
        $options_obj->setData($mail_options);

        $plugin_obj = Djebel_Plugin_Contact::getInstance();
        $email_res_obj = $plugin_obj->sendEmail('visitor@example.com', 'Hello');

        $this->assertTrue($email_res_obj->isError(), 'no email can leave a test');
        $this->assertCount(1, $this->sent_messages);
        $this->assertEmpty($this->sent_messages[0]['from']);
        $this->assertEmpty($this->sent_messages[0]['from_name']);
    }

    /**
     * Posts the form with the plugin's own listeners on, as a site runs it.
     * @param array $params message, email
     * @return string the form's HTML
     */
    private function submitForm($params = [])
    {
        $params['request_method'] = 'POST';
        $plugin_obj = Djebel_Plugin_Contact::getInstance();
        $plugin_obj->init();

        // Registered after the plugin's own, at the default priority, as a plugin that stores messages is
        Dj_App_Hooks::addAction('app.plugin.contact.message_processed', [$this, 'recordStored']);
        Dj_App_Hooks::addAction('app.plugin.contact.notification_handled', [$this, 'recordHandled']);

        try {
            $form_html = $this->renderForm($params);
        } finally {
            $removed = [];
            $removed[] = Dj_App_Hooks::removeAction('app.plugin.contact.form_start', [$plugin_obj, 'renderHoneypot']);
            $removed[] = Dj_App_Hooks::removeAction('app.plugin.contact.validate_data', [$plugin_obj, 'validateHoneypot']);
            $removed[] = Dj_App_Hooks::removeAction('app.plugin.contact.message_processed', [$plugin_obj, 'sendEmailNotification'], Djebel_Plugin_Contact::EMAIL_PRIORITY);
            $removed[] = Dj_App_Hooks::removeAction('app.plugin.contact.message_processed', [$this, 'recordStored']);
            $removed[] = Dj_App_Hooks::removeAction('app.plugin.contact.notification_handled', [$this, 'recordHandled']);
        }

        $this->assertNotContains(false, $removed, 'every listener came off');

        return $form_html;
    }

    public function recordStored($ctx = [])
    {
        $this->heard_actions[] = 'stored';
    }

    public function recordHandled($ctx = [])
    {
        $this->heard_actions[] = 'handled';
    }

    /**
     * Pins that a visitor whose message could not be emailed is told so, with the ref the reason is
     * logged under and never the reason itself, and gets the message back in the form; and that a
     * plugin that stores messages has stored it by then.
     */
    public function testVisitorIsToldWhenTheEmailFailed(): void
    {
        $this->loadMailerLib();
        $this->setMailOptions();

        // An id of its own, so only this test's log lines are looked at
        $old_req_id = Dj_App_Util::reqId();
        $req_id = Dj_App_Util::generateHash(__METHOD__ . microtime(true));
        $req_id = Dj_App_Util::reqId($req_id);

        $message_params = [
            'message' => 'Hello from the form',
            'email' => 'visitor@example.com',
        ];

        try {
            $form_html = $this->submitForm($message_params);
        } finally {
            Dj_App_Util::reqId($old_req_id);
        }

        $this->assertStringContainsString('Your message could not be sent.', $form_html);
        $this->assertStringContainsString("(ref: {$req_id})", $form_html);
        $this->assertStringNotContainsString('Message sent successfully!', $form_html);
        $this->assertStringNotContainsString('550 the test server', $form_html);
        $this->assertStringContainsString('value="visitor@example.com"', $form_html);
        $this->assertStringContainsString('Hello from the form', $form_html);
        $this->assertSame([ 'stored', 'handled', ], $this->heard_actions);

        $log_file = Dj_App_Log::file();
        $log_lines = file($log_file);
        $this->assertNotEmpty($log_lines, "nothing in the log {$log_file}");

        $ref_lines = preg_grep("#{$req_id}#", $log_lines);
        $ref_log = implode('', $ref_lines);
        $this->assertStringContainsString('550 the test server refused it', $ref_log);
    }

    /**
     * Pins that a message the mailer took is reported sent, and that it goes out as plain text: a
     * visitor's markup must not turn into a web page in the owner's inbox.
     */
    public function testVisitorIsToldWhenTheEmailWent(): void
    {
        $this->loadMailerLib();
        $this->setMailOptions();

        $message_params = [
            'message' => '<b>Hello</b> from the form',
            'email' => 'visitor@example.com',
        ];

        // After the refusing one, so this one's transport is used
        Dj_App_Hooks::addFilter('app.core.lib.mailer.filter.transports', [$this, 'filterTransportsToTake'], 1000);

        try {
            $form_html = $this->submitForm($message_params);
        } finally {
            $is_removed = Dj_App_Hooks::removeFilter('app.core.lib.mailer.filter.transports', [$this, 'filterTransportsToTake'], 1000);
        }

        $this->assertTrue($is_removed, 'the taking transport came off');
        $this->assertStringContainsString('Message sent successfully!', $form_html);
        $this->assertStringNotContainsString('visitor@example.com', $form_html);
        $this->assertCount(1, $this->sent_messages);
        $this->assertFalse($this->sent_messages[0]['is_html']);
        $this->assertStringContainsString('<b>Hello</b> from the form', $this->sent_messages[0]['body']);
    }

    /**
     * Pins that a bot reads that its message was sent also while no email can go out, and that
     * nothing is stored or emailed for it.
     */
    public function testBotReadsSuccessWhileTheMailerIsDown(): void
    {
        $this->loadMailerLib();
        $this->setMailOptions();

        $req_obj = Dj_App_Request::getInstance();
        $req_obj->set('first_name_999', 'bot');

        $message_params = [
            'message' => 'Hello from a bot',
            'email' => 'visitor@example.com',
        ];

        $form_html = $this->submitForm($message_params);

        $this->assertStringContainsString('Message sent successfully!', $form_html);
        $this->assertEmpty($this->sent_messages);
        $this->assertEmpty($this->heard_actions);
    }

    /**
     * Pins that a site without the mailer lib tells the visitor the message was not sent, rather than
     * stopping the page. A process of its own, since a class that was loaded stays loaded.
     */
    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess]
    public function testVisitorIsToldWhenTheMailerLibIsMissing(): void
    {
        $this->setMailOptions();

        $message_params = [
            'message' => 'Hello from the form',
            'email' => 'visitor@example.com',
        ];

        $form_html = $this->submitForm($message_params);

        $this->assertFalse(class_exists('Dj_App_Core_Lib_Mailer'), 'the lib must be missing here');
        $this->assertStringContainsString('Your message could not be sent.', $form_html);
        $this->assertStringContainsString('Hello from the form', $form_html);
        $this->assertSame([ 'stored', 'handled', ], $this->heard_actions);

        $plugin_obj = Djebel_Plugin_Contact::getInstance();
        $email_res_obj = $plugin_obj->sendEmail('visitor@example.com', 'Hello');
        $this->assertSame('app.plugin.contact.no_mailer_lib', $email_res_obj->code);
    }
}
