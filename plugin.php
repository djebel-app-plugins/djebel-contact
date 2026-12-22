<?php
/*
plugin_name: Djebel Contact
plugin_uri: https://djebel.com/plugins/djebel-contact
description: Contact form plugin
version: 1.0.0
load_priority:20
tags: contact, contact form
stable_version: 1.0.0
min_php_ver: 5.6
min_dj_app_ver: 1.0.0
tested_with_dj_app_ver: 1.0.0
author_name: Svetoslav Marinov (Slavi)
company_name: Orbisius
author_uri: https://orbisius.com
text_domain: djebel-plugin-contact
license: gpl2
*/



/**
 * Custom exception for honeypot detection - silently handled
 */
class Djebel_Plugin_Contact_Honeypot_Exception extends Exception
{
    // This exception is intentionally silent - no message needed
}

$obj = Djebel_Plugin_Contact::getInstance();
Dj_App_Hooks::addAction('app.core.init', [ $obj, 'init' ]);

class Djebel_Plugin_Contact
{
    // The hidden fields that catch bots: a person never fills the trap, and leaves the marker's value as it is
    const HONEYPOT_FIELDS = [
        'trap_field' => 'first_name_999',
        'marker_field' => 'last_name_999',
        'marker_value' => 'name',
    ];

    public static function getInstance()
    {
        static $instance = null;

        if (is_null($instance)) {
            $instance = new self();
        }

        return $instance;
    }

    public function init()
    {
        $shortcode_obj = Dj_App_Shortcode::getInstance();
        $shortcode_obj->addShortcode('djebel_contact', [ $this, 'renderForm' ] );

        // Add honeypot via hook
        Dj_App_Hooks::addAction('app.plugin.contact.form_start', [ $this, 'renderHoneypot' ]);
        
        // Add honeypot validation via hook
        Dj_App_Hooks::addAction('app.plugin.contact.validate_data', [ $this, 'validateHoneypot' ]);

        // Add email sending after successful submission
        Dj_App_Hooks::addAction('app.plugin.contact.message_processed', [ $this, 'sendEmailNotification' ]);
    }

    /**
     * A link can open the form filled in: djebel_plugin_contact_email and
     * djebel_plugin_contact_message in its query, with __DJ_NL__ for each line break.
     * Example: /contact?djebel_plugin_contact_message=__DJ_NL____DJ_NL__My+app+1.0.1
     *
     * @todo send a code that once entered will confirm the subscription
     * @return void
     * @throws Exception
     */
    public function renderForm($params = [])
    {
        $msg = '';
        $req_obj = Dj_App_Request::getInstance();
        $email = $req_obj->get('djebel_plugin_contact_email');
        $message = $req_obj->get('djebel_plugin_contact_message');

        // Only now, because a real line break at either end was trimmed on the way here.
        $message = str_replace('__DJ_NL__', "\n", $message);

        $email_esc = dj_esc_attr($email);
        $message_esc = dj_esc($message);

        $title = empty($params['title']) ? '' : Dj_App_String_Util::trim($params['title']);
        $cta_text = empty($params['cta_text']) ? '' : Dj_App_String_Util::trim($params['cta_text']);
        $render_agree = empty($params['render_agree']) ? 0 : 1;
        $auto_focus = empty($params['auto_focus']) ? 0 : 1;

        $email_placeholder = empty($params['email_placeholder']) ? 'Enter your email address' : Dj_App_String_Util::trim($params['email_placeholder']);
        $email_placeholder_esc = dj_esc_attr($email_placeholder);

        $message_placeholder = empty($params['message_placeholder']) ? 'Enter your message' : Dj_App_String_Util::trim($params['message_placeholder']);
        $message_placeholder_esc = dj_esc_attr($message_placeholder);

        $submit_text = empty($params['submit_text']) ? 'Send Message' : Dj_App_String_Util::trim($params['submit_text']);
        $submit_text_esc = dj_esc($submit_text);

        $agree_text_esc = '';

        if ($render_agree) {
            $agree_text = empty($params['agree_text']) ? "I agree to be notified" : $params['agree_text'];
            $agree_text_esc = dj_esc($agree_text);
        }

        if ($req_obj->isPost('djebel_plugin_contact_email')) {
            $is_form_done = false;

            try {
                // Normal validation for legitimate submissions
                if (empty($email)) {
                    throw new Dj_App_Exception('Please enter your email');
                } elseif (!Dj_App_String_Util::isEmail($email)) {
                    throw new Dj_App_Exception('Invalid email');
                }

                if (empty($message)) {
                    throw new Dj_App_Exception('Please enter a message');
                }

                $gdpr_accept = $req_obj->djebel_plugin_contact_gdpr_accept;

                if ($render_agree && empty($gdpr_accept)) {
                    throw new Dj_App_Exception('Please agree to be contacted');
                }

                $data = [
                    'email' => $email,
                    'message' => $message,
                ];

                $ctx = [];
                $ctx['data'] = $data;

                Dj_App_Hooks::doAction( 'app.plugin.contact.validate_data', $ctx );

                $data = [];
                $data['email'] = $email;
                $data['message'] = $message;
                $data['creation_date'] = date('r');
                $data['user_agent'] = $req_obj->getUserAgent();
                $data['ip'] = $req_obj->getUserIP();

                $filtered_data = Dj_App_Hooks::applyFilter( 'app.plugin.contact.data', $data );

                // Anything but an array keeps the message's own fields
                if (is_array($filtered_data)) {
                    $data = $filtered_data;
                }

                // Trigger message processed hook for saving and other actions
                $message_ctx = [
                    'email' => $email,
                    'message' => $message,
                    'data' => $data,
                ];

                Dj_App_Hooks::doAction('app.plugin.contact.message_processed', $message_ctx);

                $is_form_done = true;
            } catch (Djebel_Plugin_Contact_Honeypot_Exception $e) {
                // Honeypot detected - return fake success without saving data
                $is_form_done = true;
            } catch (Exception $e) {
                $msg = $e->getMessage();
                $msg = Dj_App_Util::msg($msg);
            } finally {
                // A refused message stays in the form, so the visitor can correct it and send again
                if ($is_form_done) {
                    $email_esc = ''; // no need to show it again
                    $message_esc = '';
                    $msg = 'Message sent successfully!';
                    $msg = Dj_App_Util::msg($msg, Dj_App_Util::MSG_SUCCESS);
                }
            }
        }
        ?>
        <style>
        /* Honeypot field — visually hidden, kept off-screen */
        .djebel-plugin-contact-optional-field {
            position: absolute;
            left: -9999px;
            top: -9999px;
            width: 1px;
            height: 1px;
            overflow: hidden;
            opacity: 0;
            pointer-events: none;
        }

        .djebel-plugin-contact-optional-field input {
            position: absolute;
            left: -9999px;
            top: -9999px;
            width: 1px;
            height: 1px;
            border: none;
            background: transparent;
            color: transparent;
        }

        /* Form layout — baseline so the form is usable on any theme; a theme may override */
        .djebel-plugin-contact-form {
            max-width: 640px;
        }

        .djebel-plugin-contact-input-group {
            display: flex;
            flex-direction: column;
            gap: 12px;
            margin: 12px 0;
        }

        .djebel-plugin-contact-email-input,
        .djebel-plugin-contact-message-textarea {
            display: block;
            width: 100%;
            box-sizing: border-box;
            padding: 10px 12px;
            font: inherit;
        }

        .djebel-plugin-contact-message-textarea {
            min-height: 140px;
            resize: vertical;
        }

        .djebel-plugin-contact-submit-btn {
            align-self: flex-start;
            padding: 10px 18px;
            font: inherit;
            cursor: pointer;
        }

        .djebel-plugin-contact-agree-section {
            margin: 12px 0;
        }

        .djebel-plugin-contact-checkbox-label {
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        </style>
        
        <?php if (!empty($title)) { ?>
            <h3 class="djebel-plugin-contact-title"><?php echo dj_esc($title); ?></h3>
        <?php } ?>
        
        <div class="djebel-plugin-contact-msg"><?php echo $msg; ?></div>

        <form id="djebel-plugin-contact-form" class="djebel-plugin-contact-form" method="post" action="">
            <?php if (!empty($cta_text)) { ?>
                <div class="djebel-plugin-contact-cta"><?php echo dj_esc($cta_text); ?></div>
            <?php } ?>
            
            <?php Dj_App_Hooks::doAction( 'app.plugin.contact.form_start' ); ?>
            
            
            <div class="djebel-plugin-contact-input-group">
                <input type="email" 
                       id="djebel_plugin_contact_email" 
                       name="djebel_plugin_contact_email" 
                       value="<?php echo $email_esc; ?>"
                       <?php echo $auto_focus ? 'autofocus="autofocus"' : ''; ?>
                       placeholder="<?php echo $email_placeholder_esc; ?>"
                       required="required"
                       class="djebel-plugin-contact-email-input" />
                
                <?php // A browser drops one line break right after the opening tag, so it gets one of its own ?>
                <textarea id="djebel_plugin_contact_message"
                          name="djebel_plugin_contact_message"
                          placeholder="<?php echo $message_placeholder_esc; ?>"
                          required="required" 
                          rows="6"
                          class="djebel-plugin-contact-message-textarea"><?php echo "\n", $message_esc; ?></textarea>
                
                <?php Dj_App_Hooks::doAction( 'app.plugin.contact.before_submit' ); ?>
                
                <button type="submit"
                        name="djebel_plugin_contact_submit"
                        class="djebel-plugin-contact-submit-btn">
                    <?php echo $submit_text_esc; ?>
                </button>
            </div>

            <?php if ($render_agree) { ?>
                <div class="djebel-plugin-contact-agree-section">
                    <label class="djebel-plugin-contact-checkbox-label">
                        <input type="checkbox" 
                               name="djebel_plugin_contact_gdpr_accept" 
                               value="1" 
                               required="required" 
                               class="djebel-plugin-contact-checkbox" />
                        <span class="djebel-plugin-contact-agree-text"><?php echo $agree_text_esc; ?></span>
                    </label>
                </div>
            <?php } ?>
            
            <?php Dj_App_Hooks::doAction( 'app.plugin.contact.form_end' ); ?>
        </form>
        <?php
    }

    /**
     * Render honeypot fields via hook, under the names getHoneypotFields() gives
     */
    public function renderHoneypot()
    {
        $honeypot_fields = $this->getHoneypotFields();
        $trap_field_esc = dj_esc_attr($honeypot_fields['trap_field']);
        $marker_field_esc = dj_esc_attr($honeypot_fields['marker_field']);
        $marker_value_esc = dj_esc_attr($honeypot_fields['marker_value']);
        ?>
        <style>
        .djebel-plugin-contact-optional { 
            position: relative; 
            height: 0; 
            overflow: hidden; 
            margin: 0; 
            padding: 0; 
        }
        </style>
        
        <div class="djebel-plugin-contact-optional">
            <input type="text"
                   name="<?php echo $trap_field_esc; ?>"
                   value=""
                   tabindex="-1"
                   autocomplete="new-password" />
        </div>

        <input type="hidden"
               name="<?php echo $marker_field_esc; ?>"
               value="<?php echo $marker_value_esc; ?>" />
        <?php
    }

    /**
     * Validate honeypot fields via hook, under the names getHoneypotFields() gives
     * @throws Djebel_Plugin_Contact_Honeypot_Exception
     */
    public function validateHoneypot()
    {
        $honeypot_fields = $this->getHoneypotFields();
        $req_obj = Dj_App_Request::getInstance();
        $trap_val = $req_obj->get($honeypot_fields['trap_field']);
        $marker_val = $req_obj->get($honeypot_fields['marker_field']);

        // SPAM if the trap is filled OR the marker is changed from its value
        if (!empty($trap_val) || (!empty($marker_val) && $marker_val != $honeypot_fields['marker_value'])) {
            throw new Djebel_Plugin_Contact_Honeypot_Exception();
        }
    }

    /**
     * The names of the hidden fields that catch bots, and the value the marker has to keep. The
     * app.plugin.contact.honeypot_fields filter can rename them, so a bot tuned to these names misses.
     * Its set is taken whole or not at all: each value is letters, digits, '_' or '-', the trap and
     * the marker differ, and neither takes a name of the form's own fields. A trap that a person
     * fills would drop every message while the page reports it sent.
     * @return array trap_field, marker_field, marker_value
     */
    public function getHoneypotFields()
    {
        $honeypot_fields = self::HONEYPOT_FIELDS;
        $filtered_fields = Dj_App_Hooks::applyFilter('app.plugin.contact.honeypot_fields', $honeypot_fields);

        if (!is_array($filtered_fields)) {
            return $honeypot_fields;
        }

        $trap_field = empty($filtered_fields['trap_field']) ? '' : $filtered_fields['trap_field'];
        $marker_field = empty($filtered_fields['marker_field']) ? '' : $filtered_fields['marker_field'];
        $marker_value = empty($filtered_fields['marker_value']) ? '' : $filtered_fields['marker_value'];

        $is_name_set = Dj_App_String_Util::isAlphaNumericExt($trap_field)
            && Dj_App_String_Util::isAlphaNumericExt($marker_field)
            && Dj_App_String_Util::isAlphaNumericExt($marker_value);

        if (!$is_name_set || $trap_field == $marker_field) {
            return $honeypot_fields;
        }

        // Every field of the form itself starts with this
        if ((strpos($trap_field, 'djebel_plugin_contact_') === 0) || (strpos($marker_field, 'djebel_plugin_contact_') === 0)) {
            return $honeypot_fields;
        }

        $honeypot_fields = [
            'trap_field' => $trap_field,
            'marker_field' => $marker_field,
            'marker_value' => $marker_value,
        ];

        return $honeypot_fields;
    }

    /**
     * Email notification hook handler. The app.plugin.contact.send_notification filter is asked
     * first, with the message's $ctx: an off word (0, false, 'no', 'off') skips the email, for a site
     * that only stores its messages; a forgotten return still sends it. The
     * app.plugin.contact.notification_handled action then gets the same $ctx with the send's result
     * as res_obj, whether the email went out or not.
     * @param array $ctx email, message, data
     */
    public function sendEmailNotification($ctx = [])
    {
        if (empty($ctx['email']) || empty($ctx['message'])) {
            return;
        }

        $send_notification = Dj_App_Hooks::applyFilter('app.plugin.contact.send_notification', true, $ctx);

        if (Dj_App_Util::isDisabled($send_notification)) {
            return;
        }

        $email_res_obj = $this->sendEmail($ctx['email'], $ctx['message']);

        if ($email_res_obj->isError()) {
            // Log error but don't fail - message is saved
            error_log('Contact form email failed: ' . $email_res_obj->msg);
        }

        $handled_ctx = $ctx;
        $handled_ctx['res_obj'] = $email_res_obj;

        Dj_App_Hooks::doAction('app.plugin.contact.notification_handled', $handled_ctx);
    }

    /**
     * Send email using PHPMailer
     * @param string $from_email
     * @param string $message
     * @return Dj_App_Result
     */
    public function sendEmail($from_email, $message)
    {
        $res_obj = new Dj_App_Result();

        try {
            // Loaded here, not in init(): init() runs on every request, but PHPMailer is
            // only needed by the rare request that actually sends.
            require_once __DIR__ . '/vendor/autoload.php';

            $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);

            $options_obj = Dj_App_Options::getInstance();

            // The site sets these in its [plugins] section, as djebel-plugin-contact.*
            $smtp_host = $options_obj->get('plugins.djebel-plugin-contact.smtp_host', 'localhost');
            $smtp_port = $options_obj->get('plugins.djebel-plugin-contact.smtp_port', 25);
            $smtp_username = $options_obj->get('plugins.djebel-plugin-contact.smtp_username');
            $smtp_password = $options_obj->get('plugins.djebel-plugin-contact.smtp_password');
            $to_email = $options_obj->get('plugins.djebel-plugin-contact.to_email', 'admin@localhost');

            // Send FROM our own address (not the visitor's) so SPF/DKIM pass;
            // fall back to the recipient address when from_email isn't set.
            $from_email_cfg = $options_obj->get('plugins.djebel-plugin-contact.from_email');
            $from_email_cfg = empty($from_email_cfg) ? $to_email : $from_email_cfg;
            $from_name = $options_obj->get('plugins.djebel-plugin-contact.from_name', 'Contact Form');

            // The visitor's address becomes Reply-To so replies reach them
            $reply_to_email = $from_email;

            $ctx = [
                'from_email' => $from_email,
                'to_email' => $to_email,
                'message' => $message,
            ];

            // What a listener returns is used only when it is an address, or for the two optional
            // fields a text; anything else keeps the plugin's own value
            $filtered_to_email = Dj_App_Hooks::applyFilter('app.plugin.contact.to_email', $to_email, $ctx);

            if (Dj_App_String_Util::isEmail($filtered_to_email)) {
                $to_email = $filtered_to_email;
            }

            $filtered_from_email = Dj_App_Hooks::applyFilter('app.plugin.contact.from_email', $from_email_cfg, $ctx);

            if (Dj_App_String_Util::isEmail($filtered_from_email)) {
                $from_email_cfg = $filtered_from_email;
            }

            $filtered_from_name = Dj_App_Hooks::applyFilter('app.plugin.contact.from_name', $from_name, $ctx);

            if (is_string($filtered_from_name)) {
                $from_name = $filtered_from_name;
            }

            // An empty one is kept: it means no Reply-To
            $filtered_reply_to = Dj_App_Hooks::applyFilter('app.plugin.contact.reply_to', $reply_to_email, $ctx);

            if (is_string($filtered_reply_to)) {
                $reply_to_email = $filtered_reply_to;
            }

            // Basic configuration
            if (!empty($smtp_host) && $smtp_host != 'localhost') {
                $mailer->isSMTP();
                $mailer->Host = $smtp_host;
                $mailer->SMTPAuth = !empty($smtp_username);
                $mailer->Username = $smtp_username;
                $mailer->Password = $smtp_password;
                $mailer->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                $mailer->Port = $smtp_port;
            }

            $mailer->setFrom($from_email_cfg, $from_name);
            $mailer->addAddress($to_email);

            if (!empty($reply_to_email)) {
                $mailer->addReplyTo($reply_to_email);
            }
            $mailer->isHTML(false);
            $mailer->Subject = 'New Contact Form Message';
            $mailer->Body = "New message from: {$from_email}\n\n{$message}";

            // Allow other plugins to modify mailer
            $mailer_ctx = [
                'from_email' => $from_email,
                'message' => $message,
            ];

            $filtered_mailer = Dj_App_Hooks::applyFilter('app.plugin.contact.mailer', $mailer, $mailer_ctx);

            // A forgotten return would leave send() to run on null, an error no catch here stops
            if ($filtered_mailer instanceof \PHPMailer\PHPMailer\PHPMailer) {
                $mailer = $filtered_mailer;
            }

            $send_result = $mailer->send();

            if ($send_result) {
                $res_obj->status(1);
            }
        } catch (\PHPMailer\PHPMailer\Exception $e) {
            $res_obj->msg = 'Mailer Error: ' . $e->getMessage();
        } catch (Exception $e) {
            $res_obj->msg = $e->getMessage();
        }

        return $res_obj;
    }

}