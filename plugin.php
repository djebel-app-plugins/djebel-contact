<?php
/*
plugin_name: Djebel Contact
plugin_uri: https://djebel.com/plugins/djebel-contact-form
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
text_domain: djebel-contact-form
license: gpl2
*/



/**
 * Custom exception for honeypot detection - silently handled
 */
class Djebel_Contact_Form_Honeypot_Exception extends Exception
{
    // This exception is intentionally silent - no message needed
}

$obj = new Djebel_Contact_Form();

class Djebel_Contact_Form
{
    private $file = '';
    public function __construct()
    {
        // Only register core init - hooks will be registered later
        Dj_App_Hooks::addAction('app.core.init', [ $this, 'init' ]);
    }

    public function init()
    {
        // Load PHPMailer only when plugin actually runs
        require_once __DIR__ . '/vendor/autoload.php';

        $file = Dj_App_Util::getCorePrivateDataDir() . '/plugins/djebel-contact-form/{YYYY}/{MM}/data_{YYYY}-{MM}-{DD}.csv';

        $replace_str = [
            '{YYYY}' => date('Y'),
            '{MM}' => date('m'),
            '{DD}' => date('d'),
        ];

        $file = str_ireplace(array_keys($replace_str), array_values($replace_str), $file);
        $this->setFile($file);

        $shortcode_obj = Dj_App_Shortcode::getInstance();
        $shortcode_obj->addShortcode('djebel_contact_form', [ $this, 'renderForm' ] );

        // Add honeypot via hook
        Dj_App_Hooks::addAction('app.plugin.contact_form.form_start', [ $this, 'renderHoneypot' ]);
        
        // Add honeypot validation via hook
        Dj_App_Hooks::addAction('app.plugin.contact_form.validate_data', [ $this, 'validateHoneypot' ]);
        
        // Add CSV saving via hook
        Dj_App_Hooks::addAction('app.plugin.contact_form.message_processed', [ $this, 'saveToCSV' ]);
        
        // Add email sending after successful submission
        Dj_App_Hooks::addAction('app.plugin.contact_form.message_processed', [ $this, 'sendEmailNotification' ]);
    }

    /**
     * @todo send a code that once entered will confirm the subscription
     * @return void
     * @throws Exception
     */
    public function renderForm($params = [])
    {
        $msg = '';
        $req_obj = Dj_App_Request::getInstance();
        $email = $req_obj->get('contact_email');
        $message = $req_obj->get('contact_message');
        $email_enc = $req_obj->encode($email);
        $message_enc = $req_obj->encode($message);

        $title = empty($params['title']) ? '' : trim($params['title']);
        $cta_text = empty($params['cta_text']) ? '' : trim($params['cta_text']);
        $render_agree = empty($params['render_agree']) ? 0 : 1;
        $auto_focus = empty($params['auto_focus']) ? 0 : 1;

        $agree_text = '';

        if ($render_agree) {
            $agree_text = empty($params['agree_text']) ? "I agree to be notified" : $params['agree_text'];
            $agree_text = Djebel_App_HTML::encodeEntities($agree_text);
        }

        if ($req_obj->isPost('contact_email')) {
            try {
                // Normal validation for legitimate submissions
                if (empty($email)) {
                    throw new Dj_App_Exception('Please enter your email');
                } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    throw new Dj_App_Exception('Invalid email');
                }

                if (empty($message)) {
                    throw new Dj_App_Exception('Please enter a message');
                }

                $contact_gdpr_accept = $req_obj->contact_gdpr_accept;

                if ($render_agree && empty($contact_gdpr_accept)) {
                    throw new Dj_App_Exception('Please agree to be contacted');
                }

                $data = [
                    'email' => $email,
                    'message' => $message,
                ];

                $ctx = [];
                $ctx['data'] = $data;
                Dj_App_Hooks::doAction( 'app.plugin.contact_form.validate_data', $ctx );

                $data = [];
                $data['email'] = $email;
                $data['message'] = $message;
                $data['creation_date'] = date('r');
                $data['user_agent'] = $req_obj->getUserAgent();
                $data['ip'] = empty($_SERVER['REMOTE_ADDR']) ? '' : $_SERVER['REMOTE_ADDR'];

                $data = Dj_App_Hooks::applyFilter( 'app.plugin.contact_form.data', $data );

                // Trigger message processed hook for saving and other actions
                $message_ctx = [
                    'email' => $email,
                    'message' => $message,
                    'data' => $data
                ];
                Dj_App_Hooks::doAction('app.plugin.contact_form.message_processed', $message_ctx);

                $email_enc = ''; // no need to show it again
                $message_enc = '';
                $msg = 'Message sent successfully!';
                $msg = Dj_App_Util::msg($msg, Dj_App_Util::MSG_SUCCESS);
            } catch (Djebel_Contact_Form_Honeypot_Exception $e) {
                // Honeypot detected - return fake success without saving data
                $email_enc = '';
                $message_enc = '';
                $msg = 'Message sent successfully!';
                $msg = Dj_App_Util::msg($msg, Dj_App_Util::MSG_SUCCESS);
            } catch (Exception $e) {
                $msg = $e->getMessage();
                $msg = Dj_App_Util::msg($msg);
            }
        }
        ?>
        <style>
        /* Contact Form Optional Field Styles */
        .djebel-contact-form-optional-field {
            position: absolute;
            left: -9999px;
            top: -9999px;
            width: 1px;
            height: 1px;
            overflow: hidden;
            opacity: 0;
            pointer-events: none;
        }
        .djebel-contact-form-optional-field input {
            position: absolute;
            left: -9999px;
            top: -9999px;
            width: 1px;
            height: 1px;
            border: none;
            background: transparent;
            color: transparent;
        }
        </style>
        
        <?php if (!empty($title)) { ?>
            <h3 class="djebel-contact-form-title"><?php echo Djebel_App_HTML::encodeEntities($title); ?></h3>
        <?php } ?>
        
        <div class="djebel-contact-form-msg"><?php echo $msg; ?></div>

        <form id="djebel-contact-form-form" class="djebel-contact-form-form" method="post" action="">
            <?php if (!empty($cta_text)) { ?>
                <div class="djebel-contact-form-cta"><?php echo Djebel_App_HTML::encodeEntities($cta_text); ?></div>
            <?php } ?>
            
            <?php Dj_App_Hooks::doAction( 'app.plugin.contact_form.form_start' ); ?>
            
            
            <div class="contact-input-group">
                <input type="email" 
                       id="contact_email" 
                       name="contact_email" 
                       value="<?php echo $email_enc; ?>"
                       <?php echo $auto_focus ? 'autofocus="autofocus"' : ''; ?>
                       placeholder="Enter your email address" 
                       required="required" 
                       class="contact-email-input" />
                
                <textarea id="contact_message" 
                          name="contact_message" 
                          placeholder="Enter your message"
                          required="required" 
                          rows="6"
                          class="contact-message-textarea"><?php echo $message_enc; ?></textarea>
                
                <?php Dj_App_Hooks::doAction( 'app.plugin.contact_form.before_submit' ); ?>
                
                <button type="submit" 
                        name="contact_submit" 
                        class="contact-submit-btn">
                    Send Message
                </button>
            </div>

            <?php if ($render_agree) { ?>
                <div class="contact-agree-section">
                    <label class="contact-checkbox-label">
                        <input type="checkbox" 
                               name="contact_gdpr_accept" 
                               value="1" 
                               required="required" 
                               class="contact-checkbox" />
                        <span class="contact-agree-text"><?php echo $agree_text; ?></span>
                    </label>
                </div>
            <?php } ?>
            
            <?php Dj_App_Hooks::doAction( 'app.plugin.contact_form.form_end' ); ?>
        </form>
        <?php
    }

    /**
     * Render honeypot fields via hook
     */
    public function renderHoneypot()
    {
        ?>
        <style>
        .contact-form-optional { 
            position: relative; 
            height: 0; 
            overflow: hidden; 
            margin: 0; 
            padding: 0; 
        }
        </style>
        
        <div class="contact-form-optional">
            <input type="text"
                   name="first_name_999" 
                   value="" 
                   tabindex="-1" 
                   autocomplete="new-password" />
        </div>
        
        <input type="hidden"
               name="last_name_999" 
               value="name" />
        <?php
    }

    /**
     * Validate honeypot fields via hook
     * @param array $ctx
     * @throws Djebel_Contact_Form_Honeypot_Exception
     */
    public function validateHoneypot($ctx)
    {
        $req_obj = Dj_App_Request::getInstance();
        $first_name_999 = $req_obj->get('first_name_999');
        $last_name_999 = $req_obj->get('last_name_999');
        
        // SPAM if first_name_999 is filled OR last_name_999 is changed from default
        if (!empty($first_name_999) || (!empty($last_name_999) && $last_name_999 !== 'name')) {
            throw new Djebel_Contact_Form_Honeypot_Exception();
        }
    }

    public function getFile(): string
    {
        $file = $this->file;
        $file = Dj_App_Hooks::applyFilter( 'app.plugin.contact_form.file', $file );
        return $file;
    }

    public function setFile(string $file): void
    {
        $file = Dj_App_Hooks::applyFilter( 'app.plugin.contact_form.set_file', $file );
        $this->file = $file;
    }

    /**
     * @param string $file
     * @param array $data
     * @return Dj_App_Result
     */
    public function writeCsv($file, $data = []) {
        $res_obj = new Dj_App_Result();
        $fp = null;

        try {
            Dj_App_Util::microtime( __METHOD__ );
            $dir = dirname($file);

            $res = Dj_App_File_Util::mkdir($dir);

            if (empty($res)) {
                throw new Dj_App_Exception('Failed to create directory ' . $dir);
            }

            $fp = fopen($file, 'ab');

            if (empty($fp)) {
                throw new Dj_App_File_Util_Exception("Couldn't create file", ['dir' => $dir]);
            }

            $fl_res = flock($fp, LOCK_EX);

            if (!$fl_res) {
                throw new Dj_App_File_Util_Exception("Couldn't lock file", ['file' => $file]);
            }

            $file_size = filesize($file);

            // new file so it needs a header
            if ($file_size < 100) {
                $header_cols = array_keys($data); // this is a row
                $header_cols = array_map('Dj_App_String_Util::formatStringId', $header_cols);
                $csv_res = fputcsv($fp, $header_cols, ",", '"', '\\');
            }

            // use csv; keep php 8.x happy and without warnings.
            $csv_res = fputcsv($fp, $data, ",", '"', '\\');

            if (empty($csv_res)) {
                throw new Dj_App_File_Util_Exception("Couldn't write to file", ['file' => $file]);
            }

            $res_obj->status(1);
        } catch (Exception $e) {
            $res_obj->msg = $e->getMessage();
        } finally {
            if (!empty($fp)) {
                flock($fp, LOCK_UN);
                fclose($fp);
            }

            $res_obj->exec_time = Dj_App_Util::microtime( __METHOD__ );
        }

        return $res_obj;
    }

    /**
     * Save message to CSV via hook
     * @param array $ctx
     */
    public function saveToCSV($ctx)
    {
        if (empty($ctx['data'])) {
            return;
        }

        $file = $this->getFile();
        $res = $this->writeCsv($file, $ctx['data']);

        if ($res->isError()) {
            error_log('Contact form CSV save failed: ' . $res->msg);
        }
    }

    /**
     * Email notification hook handler
     * @param array $ctx
     */
    public function sendEmailNotification($ctx)
    {
        if (empty($ctx['email']) || empty($ctx['message'])) {
            return;
        }

        $email_res = $this->sendEmail($ctx['email'], $ctx['message']);
        
        if ($email_res->isError()) {
            // Log error but don't fail - message is saved
            error_log('Contact form email failed: ' . $email_res->msg);
        }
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
            $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);
            
            // Sane defaults
            $smtp_host = Dj_App_Config::cfg('plugins.contact_form.smtp_host', 'localhost');
            $smtp_port = Dj_App_Config::cfg('plugins.contact_form.smtp_port', 25);
            $smtp_username = Dj_App_Config::cfg('plugins.contact_form.smtp_username');
            $smtp_password = Dj_App_Config::cfg('plugins.contact_form.smtp_password');
            $to_email = Dj_App_Config::cfg('plugins.contact_form.to_email', 'admin@localhost');
            
            // Basic configuration
            if (!empty($smtp_host) && $smtp_host !== 'localhost') {
                $mailer->isSMTP();
                $mailer->Host = $smtp_host;
                $mailer->SMTPAuth = !empty($smtp_username);
                $mailer->Username = $smtp_username;
                $mailer->Password = $smtp_password;
                $mailer->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
                $mailer->Port = $smtp_port;
            }

            $mailer->setFrom($from_email, 'Contact Form');
            $mailer->addAddress($to_email);
            $mailer->addReplyTo($from_email);
            $mailer->isHTML(false);
            $mailer->Subject = 'New Contact Form Message';
            $mailer->Body = "New message from: {$from_email}\n\n{$message}";

            // Allow other plugins to modify mailer
            $mailer = Dj_App_Hooks::applyFilter('app.plugin.contact_form.mailer', $mailer, ['from_email' => $from_email, 'message' => $message]);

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