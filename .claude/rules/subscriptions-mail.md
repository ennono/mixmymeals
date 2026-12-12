---
paths:
  - "includes/lib/class-mixmymeals-subscriptions.php"
  - "includes/lib/class-mixmymeals-mailer.php"
  - "includes/lib/class-mixmymeals-mail-log.php"
  - "templates/**"
---

# Messages to subscribers

## Messages to subscribers

`Mixmymeals_Subscriptions::send_message( $sub_id, $subject, $message )` → `sent|failed|empty|not_active` (4.12.0). **Only `may_receive_message()`**: subscriptions on, status `confirmed`, address not suppressed — pending records have no consent, finished ones are kept as proof of consent only (the privacy text says so), so neither is written to. Never `force`. Template `message.html` (`message_template()`, filter `mixmymeals_subscription_message_template`; theme → plugin fallback) inside `layout.html`, with unsubscribe link and List-Unsubscribe; placeholders `greeting`, `subject`, `message_html` (`wp_kses_post` + `wpautop`), `plan`, `plan_url`, `plan_number(_html)`, `unsubscribe_url`. Each attempt is recorded in `_mmm_sub_messages` (`META_MESSAGES`, `get_messages()`: time, user, subject, text, sent, `error`; at most `MESSAGES_MAX` 50) besides the send log — exported by the privacy exporter, deleted with the record. Edit screen: box "Messages" (`render_message_box()`; a disabled select shows the template and whether it comes from theme or plugin, or that it is missing — then the send button is disabled too); its fields post with the edit form and `save_message_box()` (own nonce `mmm_sub_message_<id>`) sends **only when its own button `mmm_sub_message_send` was the submitter**, result via `redirect_post_location` → `mmm_sub_done=message_*`. Row action "Send message". A failure's reason comes from `Mixmymeals_Mailer::last_error()` (reason key of `Mixmymeals_Mail_Log::reasons()` + detail, worded by `reason_text()`), is stored with the message and named in the notice — never point at the send log, which may be off. Since 4.12.0 the mailer logs **every** failure with a reason (`no_recipient` only in `last_error()`, it has no address; `rate_limited`; `wp_mail` with the `wp_mail_failed` message; `template_missing`). Privacy: one sentence in the subscriptions item. The consent covers mails about the subscribed plan; the box says so, the code cannot check it.
