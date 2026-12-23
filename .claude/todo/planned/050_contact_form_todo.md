# Contact form - todo

- [x] [P50] The visitor read "Message sent successfully!" even when the email could not be sent.
  Fixed 2026-12-23: a failed email shows the visitor a message with a ref, the form stays filled,
  and the reason is logged under that ref.
- [ ] [P150] The same by-hand read of `REMOTE_ADDR` that this plugin had is still in
  djebel-simple-newsletter (`plugin.php:260`) and djebel-site-dl (`plugin.php:508`). Behind a proxy
  it can record the proxy's address; `Dj_App_Request::getUserIP()` is the one to call (grep,
  2026-12-17).
