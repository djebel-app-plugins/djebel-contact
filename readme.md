# Djebel Contact

A contact form for djebel sites. Each message is emailed to the site owner, and hidden fields keep bots out.

## Usage

```
[djebel_contact]
[djebel_contact title="Get in touch" render_agree="1" agree_text="I agree to be contacted"]
```

| Parameter | Default | What it does |
|-----------|---------|--------------|
| `title` | none | A heading above the form |
| `cta_text` | none | A line of text inside the form, above the fields |
| `email_placeholder` | `Enter your email address` | The email field's placeholder |
| `message_placeholder` | `Enter your message` | The message box's placeholder |
| `submit_text` | `Send Message` | The button's text |
| `render_agree` | `0` | `1` shows a checkbox the visitor must tick |
| `agree_text` | `I agree to be notified` | The checkbox's text |
| `auto_focus` | `0` | `1` puts the cursor in the email field |

A link can open the form filled in: `djebel_plugin_contact_email` and `djebel_plugin_contact_message` in its query, with `__DJ_NL__` for each line break.

```
/contact?djebel_plugin_contact_message=__DJ_NL____DJ_NL__My+app+1.0.1
```

## Settings

In the site's `[plugins]` section:

| Setting | Default | What it does |
|---------|---------|--------------|
| `djebel-plugin-contact.to_email` | `admin@localhost` | Who gets the messages |
| `djebel-plugin-contact.from_email` | `to_email` | The sender's address; use one of the site's own domain, so SPF and DKIM pass |
| `djebel-plugin-contact.from_name` | `Contact Form` | The sender's name |
| `djebel-plugin-contact.smtp_host` | `localhost` | An SMTP server; with `localhost` PHP's own mail is used |
| `djebel-plugin-contact.smtp_port` | `25` | Its port |
| `djebel-plugin-contact.smtp_username` | none | Its login, when it needs one |
| `djebel-plugin-contact.smtp_password` | none | Its password |

The visitor's address becomes the email's Reply-To, so a reply reaches them.

## Hooks

A listener that returns the wrong kind of value, or forgets to return, leaves the plugin's own value in place.

| Hook | Kind | What it gets | What a listener can do |
|------|------|--------------|------------------------|
| `app.plugin.contact.form_start` | action | nothing | print at the start of the form |
| `app.plugin.contact.before_submit` | action | nothing | print just above the button |
| `app.plugin.contact.form_end` | action | nothing | print at the end of the form |
| `app.plugin.contact.validate_data` | action | `$ctx['data']`: `email`, `message` | refuse the message by throwing: a `Dj_App_Exception` shows its text to the visitor; a `Djebel_Plugin_Contact_Honeypot_Exception` drops it while the visitor reads that it was sent |
| `app.plugin.contact.data` | filter | the message's fields: `email`, `message`, `creation_date`, `user_agent`, `ip` | add or change fields before the message is passed on |
| `app.plugin.contact.message_processed` | action | `$ctx`: `email`, `message`, `data` | store the message, or act on it |
| `app.plugin.contact.honeypot_fields` | filter | `trap_field`, `marker_field`, `marker_value` | rename the hidden fields that catch bots; the set is used only when each value is letters, digits, `_` or `-`, the two names differ, and neither starts with `djebel_plugin_contact_` |
| `app.plugin.contact.send_notification` | filter | `true`, `$ctx`: `email`, `message`, `data` | return an off word (`0`, `false`, `no`, `off`) to skip the owner's email |
| `app.plugin.contact.notification_handled` | action | `$ctx`: `email`, `message`, `data`, `res_obj` (the send's result) | record or report how the email went |
| `app.plugin.contact.to_email` | filter | the recipient, `$ctx`: `from_email` (the visitor's), `to_email`, `message` | send elsewhere; used only when it is an address |
| `app.plugin.contact.from_email` | filter | the sender's address, the same `$ctx` | change it; used only when it is an address |
| `app.plugin.contact.from_name` | filter | the sender's name, the same `$ctx` | change it |
| `app.plugin.contact.reply_to` | filter | the visitor's address, the same `$ctx` | change it, or return `''` for no Reply-To |
| `app.plugin.contact.mailer` | filter | the PHPMailer object, `$ctx`: `from_email`, `message` | change the subject, the body or anything else before it is sent |
