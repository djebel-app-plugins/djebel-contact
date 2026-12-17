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

    protected function setUp(): void
    {
        $this->old_post = $_POST;
        $this->old_server = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_POST = $this->old_post;
        $_SERVER = $this->old_server;

        $req_obj = Dj_App_Request::getInstance();
        $req_obj->set('djebel_plugin_contact_email', '');
        $req_obj->set('djebel_plugin_contact_message', '');
        $req_obj->set('first_name_999', '');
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
}
