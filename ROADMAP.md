# Roadmap

Where the plugin stands and what comes next. Keep this file up to date when a feature ships or a decision is made, so work can continue from here at any time.

## Guiding principle

**Nothing that costs money to run.** No paid APIs, no per-message fees, no paid relay services, and no unofficial workarounds that break a platform's terms. A channel that cannot be automated under these rules gets share helpers instead (ready text and images, posted by a person).

## Status

- Current version: **2.16.1** (on GitHub; not yet submitted to WordPress.org).
- Development happens on `main`: one fully featured plugin, no long-lived feature branches or separate editions (decision 2026-12-03).
- Releases: see [README.md](README.md#releasing). Deployment to WordPress.org runs from the Release workflow once the plugin is approved.

## Shipped

**2.16.1**
- Brevo shows three kinds of keys (user, 2026-12-10): SMTP key (`xsmtpsib-`), API key (`xkeysib-`) and MCP server API key (a tick box when generating an API key; format not documented by Brevo). Only the API key works for the v3 API. The field description and the guide say so, with the path in Brevo; the refusal message for keys without `xkeysib-` names the MCP key. No detection of MCP keys (format unknown) – everything that does not start with `xkeysib-` is refused as before.

**2.16.0**
- Newsletter editor → Brevo campaign draft (request 2026-12-10). Button "Create draft in Brevo" / "Update draft in Brevo" in the preview panel; AJAX `etcf_mailing_brevo` (nonce, `edit_post` + `etcf_mailing_brevo_cap`, default `edit_others_posts`). The request also saves the newsletter (JSON through `sanitize()`, title, auto-draft → draft), so post and draft match.
- HTML is rendered in the browser with `unsubscribe: 'brevo'` whatever is chosen for copying; max. 1 MB. `ETCF_Mailing_Editor::to_brevo()`: `POST /v3/emailCampaigns` (name, subject, previewText, sender from the newsletter settings, htmlContent, `recipients.listIds` only if `list_id` is numeric). Campaign ID in post meta `_etcf_mailing_brevo` (`id`, `time`). Next time `GET` the campaign: `status` draft → `PUT`; 404 or not draft (sent, scheduled) → new draft, the old one is left alone; other errors are reported. Never `sendNow`. Filter `etcf_mailing_brevo_campaign`.
- Without key or sender the panel shows what is missing (link to the settings for admins).
- Tested against a mocked Brevo API (unit tests + browser run on staging with a temporary mock plugin); not yet against a real Brevo account.

**2.15.0**
- Newsletter editor (request 2026-12-10): generalised from the newsletter builder made for japanisch-lehrer.de (own plugin "jlde-newsletter", fixed colours and fonts). Post type `etcf_mailing` (not public, classic edit screen, revisions), content as JSON in `_etcf_mailing`, menu Share → Newsletters (`edit_posts`), link on the page "Newsletter". Row action "Use as template" (admin-post `etcf_mailing_duplicate`, nonce).
- Look from the existing mail style, no new settings: `ETCF_Mailing_Editor::style()` = `ETCF_Newsletter::palette()` + `soft` (button colour 14 % on the card, ≥ 4.5 : 1 with the text, else 7 % text colour) + `accent` + `footer` (readable on the outer colour, new `ETCF_Newsletter::readable()`), `ETCF_Newsletter::type()` with Google Fonts stylesheet, logo of `ETCF_Brevo_Template::logo()` only as JPG/PNG/GIF (else site name), legal notice of the newsletter settings, privacy page. Filter `etcf_mailing_style`.
- Renderer in JS (`assets/mailing-render.js`, also loadable in Node for tests): one card 600 px like the signup mails, blocks separated by a line, footer on the outer colour, hidden preheader, button as bgcolor cell. Blocks header, topic, event, events, text, highlight (generalised "Vokabel" block), checklist, steps, links, notice. Event blocks copy the data of an upcoming event (`ETCF_Mailing_Editor::events()`, from `feed_events()`) into editable fields, so a saved newsletter does not change when events pass.
- Unsubscribe placeholder per service (Brevo, Mailchimp, MailerLite, CleverReach, Emailit, own); default from the provider of the newsletter settings.
- All texts translatable, passed to the scripts by `wp_localize_script` (no JSON translation files needed).
- Not done: a server-side renderer (needed if an ability should return the HTML).

**2.14.0**
- Request from setting up the newsletter signup on schreiauf.de (2026-12-08): signups go through a Breakdance form action "Brevo Double-Opt-in" (own mu-plugin/plugin, not part of the toolkit) that calls `POST /v3/contacts/doubleOptinConfirmation`.
- `etcf_brevo_api_key()` / `ETCF_Newsletter::brevo_key()` + filter `etcf_brevo_api_key`: the saved key whenever it is a Brevo API key (`xkeysib-`), regardless of `enabled`/`provider`; an Emailit key gives ''. The option is not `show_in_rest`; the admin field stays a password field with empty value. Hint at the field: also used by the DOI signup, not needed by the RSS campaign.
- `ETCF_Optin_Mails` (`includes/newsletter/class-optin-mails.php`): `html('doi'|'welcome', 'api'|'form')`, `subject()`, `preheader()`, `texts()` (filter `etcf_optin_mail_texts`), filter `etcf_optin_mail_html`. Full document, 600 px table, inline styles, hidden preheader, logo from `ETCF_Brevo_Template::logo()` only if JPG/PNG/GIF (else site name), button as bgcolor cell for Outlook, footer on the outer colour like the Brevo template; DOI without unsubscribe, welcome with `{{ unsubscribe }}`. DOI link `{{ params.DOIurl }}` (API) or `{{ doubleoptin }}` (Brevo form).
- Page "Newsletter" → "Signup mails": both previews, downloads, button "Create in Brevo" / "Update in Brevo" (`POST`/`PUT /v3/smtp/templates`, DOI with `tag: "optin"`, IDs in `etcf_nl_state['optin_templates']`, a template deleted in Brevo is created again). Ability `etcf/get-optin-mails` (manage_options).
- Open: whether Brevo's DOI API needs the tag `optin` on the template could not be checked without a real signup on a customer account; the tag is set anyway.

**2.13.1**
- 2.13.0 plus the newsletter spacing of 2.12.2. (2.12.2 was tagged from 2.12.1 because 2.13.0 had not been noticed as released; schreiauf.de went from 2.12.1 straight to 2.13.1.)

**2.13.0**
- Several dates per post (artundweise.space 2026-12-03: one post per workshop, three dates each). New setting `occurrences_key` ("Dates field for several dates"), empty by default. Rows are read from ACPT repeaters (`[sub => [i => ['value' => …]]]`, checked with a saved field), ACF Pro repeaters (count + `{field}_{i}_{sub}`) and plain lists of rows. Inside a row the sub fields are looked up by the names of `date_key`, `end_date_key`, `start_keys`, `end_time_key`, `doors_key`; every other field (place, price, status, description) comes from the post.
- `ETCF_Event::all_from_post()` returns every date; `from_post()` returns the next date that is not over (or the last one), so links, share button, QR, status notices and abilities need no change. Each date has `ref` "ID-YmdHi" and UID `etcf-ID-YmdHi@host`; posts with one date keep `ref` = ID (int) and UID `etcf-ID@host`, so story image specs, file names and calendars stay exactly as before.
- Feed: with the setting, posts with a date of their own OR rows in the dates field, expanded and sorted by start (`feed_events_with_dates()`); without it the old query runs unchanged. Single .ics of one date: `event-ID.ics?date=YmdHi`. Schema: one Event per upcoming date (max 20). Weekly preview: a new post with several dates appears once under "new".
- `[etcf_dates]` and Breakdance dynamic data "Event dates" (next date, list of upcoming dates).
- Decision: no own date box in the editor. The plugin stays a reader of custom fields; the repeater comes from ACPT/ACF Pro.
- Checked against schreiauf.de before release (22 events with a date, feed with 10 events, weekly preview): calendar files, Google/Outlook links, .ics links, schema and digest identical to 2.12.1 apart from version and time stamp.

**2.12.2**
- Newsletter spacing (schreiauf.de Brevo RSS campaign, 2026-12-07): image→title and date→next image were both 16 px, so titles could not be told apart. `ETCF_Digest::email_html()` now sets full margins inline: image paragraph `0 0 12px`, h3 `0 0 4px`, date line `0 0 40px`; `ETCF_Newsletter::content()` prepends its base rule, the event's own margin comes after and wins.

**2.12.1**
- Story list frames (schreiauf.de 2026-11-30, "Neu im Programm" with "Rattenschweinefest"): `ETCF_Sharepic::fit()` took the last line to shorten from index `$max_lines - 1` instead of the actual last line, so a one-line title that did not fit became just "…". Now: a too-wide word may shrink to 80 % of the minimum, then it is hyphenated (before "sch" after a consonant, else before consonant+vowel, never inside ch/ck/sch); only then shortened.

**2.12.0**
- Newsletter diagnosis (schreiauf.de 2026-11-28: "Brevo sends nothing"): the API key field held a 16-character site password filled in by the browser (Brevo answered 401 "Key not found"), direct sending was off. Secret fields now use `autocomplete="new-password"` plus password-manager ignore attributes; a Brevo key must start with `xkeysib-` (SMTP keys `xsmtpsib-` and anything else are refused when saved, a bad saved key shows a warning).
- Feed fetch log (`etcf_feed_hits`, last 20, same user agent at most every 10 min, no IPs): page "Newsletter" shows who fetched the feed, when, and whether it held the issue or was empty, plus the current feed state. Answers "does Brevo read the feed at all?".

**2.10.2**
- Brevo (help center, RSS default template article): placeholders `{{ item.KEY }}` only inside a repeat block, `content:encoded` → `CONTENT_ENCODED`, `| safe` for HTML; campaign name/subject take `{feed.KEY}` / `{item.KEY}` with single braces, no `time_parse`. The editor preview does not fill RSS placeholders (seen by the user 2026-11-19: the template is accepted, design right, placeholders raw). Guide extended, template subject `{item.TITLE}`.

**2.10.1**
- Mail frame with a plain background: card colour shifted 8 % towards the text colour (was the unused second colour). Google Fonts stylesheet checked once a month; without weights if Google answers 400.

**2.10.0**
- Mail style from the story look: `ETCF_Newsletter::palette()` (card = background colour, text = text colour, around it the second background colour; accent for links if ≥ 3 : 1 on the card, else text colour; text forced to ≥ 4.5 : 1), `::type()` (fonts of the story images, capitals, letter spacing; neutral font setting = no Google Fonts), `::content()` adds inline styles to `ETCF_Digest::email_html()`. Fixes light text on white in dark looks.
- Newsletter feed carries the styled content in a table with its own background (`feed_content()`), so it stays readable in templates that do not match.
- Brevo template (`ETCF_Brevo_Template`): YAML for the developer mode of Brevo's drag-and-drop editor, structure taken from the YAML Brevo shows for its RSS default template (version 3.0.1: body → wrapper rows → grid-row → grid-column → text / image / text-button; repeat block = grid-row with `loop: 'item in params.items | slice:":1"'`, `isCustomBlock`, `customBlockId` 5f5a244c5b80624620552602). Shows `{{ item.TITLE }}`, `{{ item.CONTENT_ENCODED | safe }}`, button to `{{ item.LINK }}`, footer with the legal notice of the newsletter settings, `{{ mirror }}`, `{{ unsubscribe }}`. Stable element IDs (md5 of site + name). `user-hash` of the account is left out. Copy button and download on the page "Newsletter".
- Weekly preview page shows the mail as iframe.

**2.9.0**
- Telegram chat fields accept links: `ETCF_Telegram_Settings::parse_chat()` turns t.me / telegram.me / tg://resolve links into `@name`, private links `t.me/c/<id>/…` into `-100<id>`; three-part links (`…/<topic>/<message>`) set the topic, which then wins over the topic field. Bare names get `@`. Invite links are refused (settings error, old value kept) – the Bot API cannot resolve them.

**2.8.0**
- Telegram: optional second chat (`chat_id_2`, `thread_id_2`), e.g. a public announcement channel next to the group. One bot, every post goes to all targets (`ETCF_Telegram_Settings::targets()`, duplicates dropped). One failing target does not stop the others; an error with data `partial` counts as delivered (`ETCF_Telegram::delivered()`), so the weekly preview and "Today" are not posted twice, and the status names the chat that failed. Decision: two fixed fields instead of a list – covers group + channel without a repeater UI.

**2.7.0**
- Story headings follow the website's heading style: `ETCF_Fonts::heading_style()` reads weight, `text-transform` and `letter-spacing` of the h1 rules in Breakdance's `global-settings.css` (if Breakdance is there, unset means browser default, theme.json is not asked), else theme.json (`elements.heading`, then `h1`). px/rem related to a 48 px heading. Filter `etcf_site_heading_style`.
- Capitals: choice `site` (default) / 1 / 0. Letter spacing: `site` (default), `tight` (−0.015 em) and `wide` (+0.04 em) relative to the website, `none`. One-time migration (`etcf_settings_rev` 1): saved capitals 0 and spacing `normal` become `site`. `DESIGN` 7.

**2.6.0**
- Letter spacing of headings is its own setting (`sharepic_heading_tracking`: tight −0.015 em, normal, wide +0.04 em), independent of capitals. Decision: no automatic extra spacing for capitals any more — large display type often looks better slightly tighter, and the user picks. `DESIGN` 6.

**2.5.1**
- Cleanup: story images whose day is over (date in the file name before yesterday) go in the daily cleanup, besides the 21-day rule; QR codes replace older files of the same event and format (the hash contains the plugin version, so every update used to leave a full set behind).

**2.5.0**
- Bundled translations again (`ETCF_I18n`): loaded after the language pack, so new strings never show in English next to translated ones while translate.wordpress.org or a hand-copied pack lags behind. Reverses the 2.3.0 decision to rely on language packs only.
- Big word on story images ("Tomorrow", "Today", date, status): one line from 200 down to 72 px, else two lines down to 56 px; no more "TOMORR…" in wide fonts. `DESIGN` 5.

**2.4.1**
- Story images settings page usable on phones (two-column grid only from 1101 px).

**2.4.0**
- Story image design without a layout editor: looks (presets, one from the theme / Breakdance colours), background as colour, gradient or picture with veil, headings in capitals (tracking 0.04 em, drawn letter by letter with real advance widths).
- Live preview of unsaved settings on the page "Story images" (admin-post `etcf_sharepic_preview`, settings overridden per request with `ETCF_Settings::override()`, nothing cached) and a WCAG contrast check: weakest 40 px cell of the background against text (4.5), info lines and web address (3). Info lines and web address are pushed towards the text colour until 3.5 : 1 on the lightest and the darkest spot of the background. A script renders every look and checks text ≥ 4.5 and small lines ≥ 3 (all pass).
- Shadows multiplied onto the canvas, so they work on any background.
- Decided against a layout editor: the layout stays fixed and tuned for Instagram's safe zones; what changes is colour, background and type.

**2.3.0**
- Prefix `etcf` everywhere, translations from translate.wordpress.org, donations tab, Instagram through the Facebook Page, calendar links hidden after the event, Telegram "Today" with sound optional.

**2.2.0**
- Cancelled and postponed events from a status field: schema.org `eventStatus`, iCalendar `STATUS` and `SEQUENCE`, title prefix in calendars and all texts, story images say "Cancelled" with a grey picture, no reminder stories; one notice on Telegram, Mastodon and Bluesky (action `etcf_status_notice`).
- Mastodon and Bluesky: weekly preview, optional "Today" post, cancellation notice, story images attached; texts fitted to 500 / 300 characters, Bluesky link facets.
- QR code per event page: own encoder (byte mode, versions 1–40, error correction raised where it fits; checked with OpenCV and the `qrcode` reference library), SVG and PNG, share page, link types `qr_svg` / `qr_png`.
- Sharing without a login: share button for event pages (`[event_toolkit_share_button]`; Web Share with text and a story image showing the date, copy on computers) and the share kit for members on a password-protected page (`[event_toolkit_share_page]`, not cached, noindex). Story images on the website come from signed URLs (HMAC of the spec), so only images the site handed out can be rendered. Decided against Shariff: it shares URL and title only, no texts or images, and on phones the system share sheet does more.
- Share page in its own menu (capability `edit_posts`), today first, dashboard box; story settings in their own tab.
- Page "Newsletter": guides for Brevo (RSS, `{{ item.CONTENT_ENCODED }}`), Mailchimp (`*|RSSITEM:CONTENT_FULL|*`), MailerLite (paid plans), other services; direct sending through Brevo (`emailCampaigns` + `sendNow`, `{{ unsubscribe }}`) or Emailit (`campaigns`, recipients, `send`, `{{unsubscribe_url}}`) at issue time, test mail, mail preview.

**2.1.0**
- Own admin menu "Event Toolkit" with an overview: plan of the next 7 days (events and everything that goes out) next to the state of all channels.
- Story images (1080 × 1920 JPEG, GD) for the weekly preview and every event, in the fonts of the website (Breakdance / theme.json; TTF from the theme or Google Fonts; no bundled fonts: fallback is a neutral font already on the server, DM Sans from Twenty Twenty-Two or a system font), heading weight as on the website.
- Share page: texts for WhatsApp (formatted) and Signal (plain), copy buttons, wa.me link, image downloads, Web Share on phones; optional reminder mail at issue time.
- Instagram stories through the official Instagram API (Instagram login): weekly overview, every event the day before and on the day; weekly token refresh, retries, 7-day plan and log.
- Telegram: optional silent "Today" message on event days.
- Newsletter feed: optionally only in weeks in which an event was added.

**2.0.0**
- Merge of "Add to Calendar from Custom Fields" and "Event Digest for Telegram"; settings are taken over.
- Weekly preview with fixed issue times, shared by Telegram and the newsletter feed (RSS, one item per issue).
- Abilities for the WordPress Abilities API (list-events, get-event, get-weekly-preview, post-weekly-preview-to-telegram).

**1.x**
- .ics per event, Google and Outlook links, subscribable calendar feed (webcal), schema.org Event markup, Breakdance dynamic data, shortcode.

## Needs verification

All API clients below are tested against mocked APIs only.
- **Brevo template (YAML)**: accepted without `user-hash` and design right (user, 2026-11-19). Still open: repeat block filled in a real RSS campaign, `| safe` renders the HTML, Google font loaded.
- **Brevo RSS campaign on schreiauf.de**: check the feed fetch log after Monday 30 Nov 10:00 to see whether and when Brevo reads the feed (user agent of Brevo's fetcher still unknown, then add it to `agent_name()` if not recognised).
- **Brevo and Emailit direct sending** with real accounts: campaign creation, recipients, sending, test mail; Emailit response shape (`id` vs. `data.id`).
- **Mastodon and Bluesky** with real accounts: media upload, image descriptions, Bluesky facets and aspect ratio.
- **Instagram with a real account.** The API client is tested against a mocked API only. Needs a business account and a Meta app (development mode) with a long-lived token. Check: container creation with `media_type=STORIES`, status polling, publishing, token refresh after 7 days, behaviour when Instagram cannot fetch the image.

## Next

**Planned (decided 2026-11-26, in this order):**
1. **artundweise.space: port the event fields from ACF to ACPT.** Today the events are normal posts in category `workshop` with the ACF group "Event-Felder" (`untertitel`, `datum`, `datum_bis`, `uhrzeit` free text, `kosten`). Move them to ACPT (fields with the same meta keys where possible, data kept), so the site matches schreiauf.de. Event Toolkit 2.11.1 is installed there and configured to these fields (post type `post`, venue "Art und Weise, Prälat-Esser-Straße 17, 41189 Mönchengladbach").
2. **Events with several sessions.** The workshops there have 2–3 sessions, but only the first and last day are stored and the times are free text, so the plugin shows one all-day event over 11–14 days (calendar, schema.org). Plan: a repeater field "sessions" (date, start, end) on the event; per session one VEVENT in the .ics feed and one schema.org Event (or `subEvent`), weekly preview, "Today" and story images per session. Posts without the repeater work as before (schreiauf.de unaffected). Also: the fixed venue (`venue_name`/`venue_address`) as fallback for `LOCATION` in the .ics, which is empty today when no location field is set; price text like "45 € pro Termin" should not lose its "per session" meaning.

Ideas, nothing decided yet. Same rule: nothing that costs money to run.
- Newsletter signup form that adds contacts to Brevo or Emailit directly (double opt-in handled by the service), as shortcode and Breakdance element.
- Instagram story for cancellations (currently: no promotion stories, notice only on Telegram, Mastodon and Bluesky).
- Abilities for the new features (post to Mastodon/Bluesky, send newsletter test, QR code URL).

## Design decisions

### Reminder rhythm
Reminders should help people come without wearing them out: whoever gets too much mutes the channel or unsubscribes and then also misses the next weekly preview. Repetition works up to about three contacts and then turns into annoyance; varied content wears out more slowly. So the frequency follows how intrusive each channel is:
- **E-mail newsletter** (most intrusive): at most once a week, no reminders. Option to send only when something was added.
- **Telegram** (push notifications): the weekly preview; optionally one silent "Today" message per event day, bundled, and not on the issue day.
- **Instagram stories** (pull, no notifications, gone after 24 h, each story reaches only a fraction of followers): weekly overview, the day before and the day itself, posted at the same time of day so they do not overlap. No day-before story on the issue day. More than three events on one day share one story. "Tomorrow" and "Today" look different.
- **Cancellations** always go out.

### Not planned
- **WhatsApp channels or groups:** no official API for channels; the official Cloud API charges per recipient in groups; unofficial services risk a ban. Covered by the share helpers.
- **Signal:** no official bot API, and its terms forbid automated messages. Covered by the share helpers.
- Paid relay services (Buffer, Later, whapi and the like).
