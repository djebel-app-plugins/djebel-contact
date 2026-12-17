# Contact form - todo

- [ ] [P50] The visitor reads "Message sent successfully!" even when the email could not be sent:
  `sendEmailNotification()` only writes a line to the PHP error log, and `renderForm()` never hears
  of it. With a plugin that stores the messages nothing is lost; without one the message is gone
  (read, 2026-12-17).
- [ ] [P150] The same by-hand read of `REMOTE_ADDR` that this plugin had is still in
  djebel-simple-newsletter (`plugin.php:260`) and djebel-site-dl (`plugin.php:508`). Behind a proxy
  it can record the proxy's address; `Dj_App_Request::getUserIP()` is the one to call (grep,
  2026-12-17).
