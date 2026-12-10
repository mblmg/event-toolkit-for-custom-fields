=== Event Toolkit for Custom Fields ===
Contributors: mblmg
Donate link: https://www.paypal.com/donate/?hosted_button_id=77FT7TBQCZPPS
Tags: events, calendar, newsletter, instagram, telegram
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.16.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Spread the events you keep in custom fields: calendar links and feeds, search engine markup, Telegram, Instagram stories and newsletters.

== Description ==

Your events already have a date, a start time and a location in custom fields. This plugin takes exactly those fields and gets the events out to where people are, without entering anything twice.

**Calendars**

* An .ics file per event for Apple Calendar, Outlook, Thunderbird and most phone calendars
* Links that open Google Calendar, Outlook.com or Outlook / Microsoft 365 with the event filled in
* A subscribable calendar feed with all upcoming events. Calendar apps re-fetch it regularly, so new and changed events show up for subscribers automatically.

**Search engines**

* Structured data (schema.org Event as JSON-LD) on each event page, so search engines like Google can list the event with date, time and place

**Weekly preview**

Once a week, a preview of what is coming up: the events of the next days, plus the events added to the programme during the past week. In weeks without either, nothing goes out. The same preview is available on two channels:

* **Telegram:** a bot posts it to a group, a topic in a group or a channel, with the link preview and image of the next event
* **E-mail newsletter:** an RSS feed with one entry per week, ready for the RSS campaigns of newsletter services such as Brevo, CleverReach or Mailchimp. Optionally only in weeks in which an event was added.
* **Telegram, on event days (optional):** one short "Today" message with the events of the day, silent by default (no notification sound)

**Instagram stories**

* Story images (1080 × 1920) in the look of your website: its fonts, your colours, the event picture as a polaroid. Ready looks (one of them from your website's colours), a colour, a gradient or your own picture as background, headings in capitals, and a live preview that checks whether all texts stay readable
* Posted automatically through the official Instagram API, free of charge: the weekly overview, and every event the day before and on the day
* Built not to overwhelm followers: no extra story for tomorrow on the day of the weekly overview, and many events on one day share one story

**Newsletter**

* The weekly preview as RSS feed for the RSS campaigns of Brevo, Mailchimp, MailerLite and other services, with step-by-step guides
* Or sent directly as campaign through the API of Brevo or Emailit, at the time of the weekly preview
* In the colours and fonts of the website (as set for the story images), in the feed, the direct mails and the previews
* A ready Brevo template (YAML for the developer mode of the Brevo editor) with logo, the whole preview, a button to the programme and footer – copy or download
* Signup mails in the same look: the confirmation mail (double opt-in) and the welcome mail as HTML for Brevo templates – preview, download, or create them in Brevo with one click
* Optionally only in weeks in which something was added
* Newsletter editor for everything beyond the weekly preview: put a newsletter together from blocks (header, topic with picture, event from the programme, event list, text, highlight, check list, steps, link list, notice) with a live preview for phone and desktop, in the colours, fonts and logo of the website. Copy the finished HTML into Brevo, Mailchimp, MailerLite, CleverReach or any other service, with the right unsubscribe placeholder. Saved newsletters serve as templates for the next one. With a Brevo API key, one click creates the newsletter as campaign draft in Brevo (and updates it later); you send it from Brevo

**Mastodon and Bluesky**

* The weekly preview and an optional "Today" post on event days, with the story images attached
* Texts fitted to the length limits of both networks

**Cancelled and postponed events**

* One status field: search engines and subscribed calendars show the cancellation, the weekly preview and all texts mark the event, stories stop advertising it
* One short notice on Telegram, Mastodon and Bluesky

**QR codes**

* A QR code of every event page for posters and flyers (SVG for print, PNG), on the page "Share", in Breakdance and as shortcode

**Share by hand**

* WhatsApp channels and Signal groups cannot be automated without costs or breaking their rules. The page "Share" has everything ready: the text to copy, the story images to download, and on phones a button that hands images and text to WhatsApp, Signal, Instagram or any other app.
* Optional reminder mail at the time of the weekly preview.
* The page "Share" has its own menu item for everyone who may write posts, and a "Share today" box on the dashboard.

**Share on the website, without a login**

* A share button for event pages (`[etcf_share_button]`): on phones it hands the text with date, place and link, and a story image where the browser can, to WhatsApp, Signal, Telegram or any other app; on computers it copies text and link. Nothing loads from other services, and nothing is sent anywhere before someone taps.
* The share page for members (`[etcf_share_page]`): put it on a password-protected page, and members share the week's texts and images without a WordPress account.

**Page builders**

* All calendar links as dynamic data in Breakdance (category "Add to Calendar") and as a shortcode for any other theme or builder
* Several dates per event from a repeater field (ACPT, ACF Pro): each date counts on its own, and `[etcf_dates]` shows the upcoming dates on the event page

**AI agents**

* Abilities for the WordPress Abilities API: list upcoming events, get the details of an event, get the weekly preview, and post the weekly preview to Telegram. MCP adapters offer them to AI agents as tools, so agents get the events ready-made instead of reading raw custom fields.

The plugin reads regular post meta, so it works with Advanced Custom Fields (ACF), ACPT, Meta Box text fields and plain custom fields. Dates are recognised in the common storage formats: 2026-12-09 (ACPT), 20261209 (ACF), 09.12.2026, 12/09/2026 and Unix timestamps.

= How start and end are calculated =

* Start time: the first field with a value from the list of start time fields. Example: "doors, start" uses the doors time and falls back to the start time.
* If one of them is set as doors time field, search engines and the weekly preview show the doors time and the start of the programme separately.
* No start time at all: the event is added as an all-day event.
* End time: if it is earlier than the start time, the event ends on the next day.
* No end time: start plus the default duration (3 hours unless you change it).

= Addresses =

* Single event: /calendar/event-{ID}.ics
* Subscription feed: /calendar/events.ics (linked as webcal://)
* Weekly preview for newsletters: /calendar/weekly.xml

Base path and file names can be changed in the settings.

== Installation ==

1. Install and activate the plugin.
2. Open "Event Toolkit" in the admin menu. The overview shows what goes out in the coming days and which channels are on.
3. On the page "Events", enter the post type of your events and the names of your date, time and location fields. The page lists the field names of a sample event and shows a preview of the next events, so you can check the result right away.
4. Add the calendar links to your event template:
   * Breakdance: choose the dynamic data category "Add to Calendar" in the link field of a button or text link. To hide the button after the event, give it (or its container) the condition "Dynamic data", field "Event as .ics file", "is not empty".
   * Any other theme or builder: use the shortcode, e.g. `[etcf_calendar_link type="ics" text="Add to calendar"]`. After the event it returns nothing.
5. Optional: set day and time of the weekly preview, connect a Telegram bot, enter the newsletter feed address in your newsletter service, and connect Instagram.

== Frequently Asked Questions ==

= Which link types are available? =

`ics`, `google`, `outlook`, `office365` for a single event, and `feed`, `webcal`, `feed_google` for the subscription. Without the `text` attribute the shortcode returns only the URL.

= Does a downloaded .ics file update itself? =

No. A downloaded file is a one-time copy. For automatic updates, offer the subscription link (webcal). Subscribed calendars re-fetch the feed regularly; Google Calendar can take up to a day.

= Does it work with page caching? =

Yes. The calendar files and feeds tell caching plugins not to cache them.

= What does the structured data contain? =

Name, start and end, doors time, description (description field, excerpt or the beginning of the post content), featured image, venue and address, organizer, and optionally the ticket link and price. The first location field is read as venue name, the other location fields as address. An address like "Main Street 1, 12345 City" is split into street, postal code and city. The settings page shows the generated data for the next event and links to Google's Rich Results Test.

If another plugin already outputs event markup for the same posts, turn the option off in the settings to avoid duplicates.

= How do I connect Telegram? =

1. In Telegram, create a bot with @BotFather (`/newbot`) and paste the token on the page "Telegram".
2. Add the bot to your group (or as administrator to your channel). In a group with topics, send `/start@YourBotName` in the topic the preview should go to. The bot does not answer; it only reads the chat ID.
3. Click "Find chats", copy the chat ID (and topic ID) into the settings and save.
4. Check the preview, post it once to test, then turn on "Post automatically every week".

= How do I connect Instagram? =

1. Switch your Instagram account to a business account (free, in the Instagram app) and link it to the Facebook Page of your organisation. Instagram only allows stories through the API for business accounts.
2. Make sure your Facebook account has access to that Page and full access to the Instagram account (in a business portfolio: Settings → Instagram accounts → People).
3. On developers.facebook.com, create an app with the use case "Manage messaging & content on Instagram". Open Use cases → Customize → "API setup with Facebook login" and click "Add required content permissions". The app can stay in development mode, because it only posts to your own account.
4. In the Graph API Explorer (developers.facebook.com/tools/explorer), select the app, add the permissions instagram_basic, instagram_content_publish, pages_show_list, pages_read_engagement and business_management, click "Generate Access Token" and select your Page and Instagram account.
5. Extend the token: click the (i) next to it, "Open in Access Token Tool", then "Extend Access Token". Copy the extended token.
6. Paste it on the page "Instagram" and save. The plugin finds the Instagram account and keeps the token of your Page. Check the plan for the next days and turn on automatic stories.

The Access Token Tool says the extended token expires after 60 days. That is your own Facebook token, which the plugin does not keep. The Page token made from it has no expiry date. It only stops working in certain cases, for example when you change your Facebook password, lose access to the Page or remove the app. Then the plugin shows a notice in the admin area with a link to connect Instagram again.

Other tokens work as well: those of older apps with "API setup with Instagram login" (starting with IGAA; the plugin renews them every week) and system user tokens from Meta's newer "API setup with Unified login". With the latter, Meta did not always grant access to the Instagram account in our tests; if the plugin cannot find the account, enter its ID on the page "Instagram". Instagram downloads the images from your site, so the uploads folder must be publicly reachable.

= Can the stories contain a link? =

No. Instagram does not allow link stickers in stories posted through the API. The images show your web address instead (bottom line on the page "Share").

= How do I change the look of the story images? =

Under Event Toolkit → Story images. Click one of the looks (the first uses the colours of your website), then change what you like: one colour, a gradient or a picture of your media library as background, text and accent colour, fonts, headings in capitals. The preview next to the settings shows your changes before you save them, as single event, "Today" image and weekly preview. It also measures the contrast of all texts against the background (WCAG: 4.5 : 1 for text, 3 : 1 for the small grey lines and the web address) and says where they would be hard to read. On a picture, raise the veil until the warning goes away. The small grey lines and the web address are adjusted automatically if they would get too weak.

= Which fonts do the story images use? =

The main fonts of your website: the plugin reads them from Breakdance or from the theme (theme.json). Image rendering needs TrueType or OpenType files, while websites usually load WOFF2. If the theme does not ship a .ttf or .otf, the plugin downloads the font once from Google Fonts. The plugin ships no fonts of its own: without the website's fonts it uses a neutral font that is already on the server, DM Sans from the default theme Twenty Twenty-Two or a common system font (DejaVu Sans, Liberation Sans, Noto Sans, FreeSans, Arial). You can also enter other fonts under Event Toolkit → Story images.

= Why can't the plugin post to WhatsApp or Signal? =

WhatsApp has no interface for channels, and its business API charges per message and recipient in groups. Signal has no bot interface, and its terms forbid automated messages. Services that work around this break those rules and risk your number being blocked. The page "Share" makes posting by hand quick instead.

= How do members share events without a WordPress account? =

Create a page, protect it with a password (Visibility: Password protected) and add the shortcode `[etcf_share_page]`. Give the link and the password to your members. The page is not cached and not shown to search engines. With Breakdance, use the element "Shortcode". The buttons take the classes of your theme with `button_class="…"` and `button_class_secondary="…"`.

= How do I show the dates of a workshop with several dates? =

Add a repeater field to your events (ACPT or ACF Pro) with sub fields named like your date, start and end fields, and enter its name under Events → "Dates field for several dates". On the event page, `[etcf_dates]` lists the dates that are not over, `[etcf_dates show="next"]` shows only the next one, `show="all"` includes past dates, `limit="3"` shortens the list. In Breakdance, the same is in the dynamic data category "Event dates".

= How do I add a share button to event pages? =

Add `[etcf_share_button]` to the event template (in Breakdance with the element "Shortcode"). Attributes: `label` (default "Share"), `copy_label` (default "Copy text and link"), `class` for your theme's button class, `image="no"` to share the text only, and `id` for a specific event. After the event the button disappears.

= Where do the signup mails come from? =

Under Event Toolkit → Newsletter, "Signup mails" shows the confirmation mail (double opt-in) and the welcome mail in the look of the weekly preview. Download them as HTML for templates in Brevo, or – with a saved Brevo API key – let the plugin create and later update both templates in Brevo. Use the confirmation template in your signup form and the welcome template in a Brevo automation. The confirmation link is `{{ params.DOIurl }}` when your signup form calls the Brevo interface, `{{ doubleoptin }}` with a Brevo signup form.

= How do I write a newsletter of my own? =

Under Share → Newsletters, create a new newsletter. Add blocks on the left – "Event" takes picture, title, date and link of an event from the programme, "Event list" adds the next dates – and watch the preview on the right, in the look of your website (colours and fonts as set for the story images, logo of the site). "Still empty" lists required fields that are missing. Choose your service under "Footer and unsubscribe link", then click "Copy HTML" and paste it into the HTML or code editor of your service. "Use as template for a new newsletter" in the list copies a newsletter with all blocks. Newsletters are not shown on the website.

With a Brevo API key and a sender address saved on the page "Newsletter", editors and administrators also see "Create draft in Brevo": it creates a campaign draft with name, subject, preview text and the newsletter (with Brevo's unsubscribe link), for the list of the weekly newsletter if one is set. Clicking again updates the same draft. Nothing is sent: check the draft in Brevo, choose the recipients and send it there. If the campaign was sent or deleted in the meantime, a new draft is made.

= How do I use the newsletter feed? =

Create an RSS campaign in your newsletter service and enter the feed address shown on the page "Weekly preview". The feed has one entry per week with the whole preview as HTML, so the service sends one mail per week. In weeks without upcoming or new events the feed stays empty, and no mail is sent.

= The Telegram post came late. =

WordPress runs scheduled tasks when someone visits the site. On sites with few visitors, set up a real cron job at your host that calls `wp-cron.php` every 15 minutes.

= Which abilities are there for AI agents? =

* `etcf/list-events`: upcoming events in a period, with date, time (doors and start), venue, image, ticket link and calendar links
* `etcf/get-event`: one event by post ID or URL
* `etcf/get-weekly-preview`: the weekly preview as data, as Telegram text and as e-mail HTML
* `etcf/post-weekly-preview-to-telegram`: posts the weekly preview to the configured chat
* `etcf/get-optin-mails`: the confirmation mail (double opt-in) and the welcome mail for newsletter subscribers, with subject, preheader and HTML for Brevo

The first three only return what visitors can see on the website anyway. Posting to Telegram and the signup mails are limited to administrators. The abilities appear for AI agents once an MCP adapter is installed (for example the MCP Adapter plugin).

= Developer hooks =

* Filter `etcf_event` ($event, $post): change the event data before output.
* Filter `etcf_feed_query_args` ($args): change the query for the subscription feed and the weekly preview.
* Filter `etcf_schema` ($data, $event, $post): change the structured data, e.g. add performers. Return an empty array to output nothing.
* Filter `etcf_digest_events` ($selection, $issue): change the events of a weekly preview (`week` and `new`).
* Filter `etcf_digest_email_html` ($html, $selection): change the newsletter HTML (before the website style is applied).
* Filter `etcf_newsletter_content` ($html, $selection): change the styled newsletter HTML.
* Filter `etcf_newsletter_palette` ($palette, $style): change the colours of the mails and the Brevo template.
* Filter `etcf_brevo_template` ($document): change the Brevo template before it is written as YAML.
* Filter `etcf_newsletter_logo` ($attachment_id): logo in the Brevo template and the signup mails (default: custom logo, else site icon).
* Filter `etcf_optin_mail_texts` ($texts, $type): texts of the signup mails (`doi` or `welcome`): `subject`, `preheader`, `heading`, `paragraphs`, `button`, `note`.
* Filter `etcf_optin_mail_html` ($html, $type, $doi_link): the finished HTML of a signup mail.
* Function `etcf_brevo_api_key()` and filter `etcf_brevo_api_key` ($key): the Brevo API key saved on the page "Newsletter", for other plugins such as a signup form with double opt-in. Empty if none is saved or the key is no Brevo API key.
* Filter `etcf_mailing_style` ($style): colours (`colors`), fonts (`fonts`), `logo`, `notice` and `privacy` link of the newsletter editor.
* Filter `etcf_mailing_brevo_campaign` ($data, $post_id): the campaign data sent to Brevo (`name`, `subject`, `previewText`, `sender`, `htmlContent`, `recipients`).
* Filter `etcf_mailing_brevo_cap` ($capability): who may create Brevo drafts from the newsletter editor (default `edit_others_posts`).
* Filter `etcf_tg_message` ($message, $selection): change the Telegram message (Telegram HTML).
* Filter `etcf_tg_today_message` ($message, $events): change the "Today" message.
* Filter `etcf_share_text` ($text): change the texts on the page "Share".
* Filter `etcf_sharepic_fonts` ($files): font files of the story images (`display`, `text`, `bold`).
* Filter `etcf_sharepic_presets` ($presets): the looks on the page "Story images" (`label` and `values` with the settings `sharepic_bg`, `sharepic_paper`, `sharepic_paper2`, `sharepic_ink`, `sharepic_accent`, `sharepic_heading_caps`).
* Filter `etcf_site_fonts` ($fonts): the detected fonts of the website (`heading`, `text`).
* Filter `etcf_ig_plan` ($items, $now): change the stories planned for a day.
* Filter `etcf_hide_past_calendar_links` ($hide, $event): return false to keep the calendar links of events that are over.

== External services ==

The plugin does not load external scripts and does not track visitors. The .ics files, the subscription feed, the newsletter feed and the story images are generated on your own server. External services are only involved as described below.

**Calendar links.** The optional calendar links send the visitor to a third-party calendar service. This only happens when a visitor clicks such a link. The link contains the event title, date and time, location, description and the URL of the event page.

* Google Calendar ("Google Calendar" link and "subscribe in Google Calendar" link): provided by Google LLC. [Terms of Service](https://policies.google.com/terms), [Privacy Policy](https://policies.google.com/privacy)
* Outlook.com and Outlook / Microsoft 365 ("Outlook" links): provided by Microsoft Corporation. [Services Agreement](https://www.microsoft.com/servicesagreement), [Privacy Statement](https://privacy.microsoft.com/privacystatement)

If you do not want to offer these services, simply do not place these links on your site.

**Telegram (optional).** Only when you enter a bot token, the plugin connects to the Telegram Bot API (api.telegram.org), provided by Telegram:

* When the weekly preview is due, or when an administrator clicks "Post this preview to the chat now", the plugin sends the message (event titles, dates, times, venues and links to your site) together with the bot token and the chat ID to Telegram. Telegram then loads the page of the next event to build the link preview.
* When an administrator clicks "Find chats", the plugin asks Telegram for the bot's recent updates (chats and topics the bot was added to or received commands in).

No data about visitors of your site is sent. [Terms of Service](https://telegram.org/tos), [Bot Developer Terms](https://telegram.org/tos/bot-developers), [Privacy Policy](https://telegram.org/privacy)

**Instagram (optional).** Only when you save an Instagram access token, the plugin connects to the Instagram API (graph.facebook.com, or graph.instagram.com for tokens of older apps), provided by Meta Platforms:

* When you save the token or click "Check connection", it asks for the account name and type.
* At the set time of day, or when an administrator clicks "Post today's stories now", it sends the address of a story image on your site; Instagram then downloads the image (event title, date, time, venue and picture) and publishes it as story.
* Once a week it renews access tokens of older apps (Instagram Login), which otherwise expire after 60 days.

No data about visitors of your site is sent. [Terms of Use](https://help.instagram.com/581066165581870), [Platform Terms](https://developers.facebook.com/terms/), [Privacy Policy](https://privacycenter.instagram.com/policy)

**Google Fonts (optional).** Only when the story images use the fonts of your website and the theme does not ship them as .ttf or .otf file, the plugin downloads these font files once from Google Fonts (fonts.googleapis.com, fonts.gstatic.com), provided by Google LLC, and keeps them in the uploads folder. Only the font name and weight are sent. For the newsletter, the plugin asks Google Fonts once a month whether it has the website's fonts; the mails and the Brevo template then link the font stylesheet of Google Fonts, which the mail program of a recipient may load. Choose "Neutral standard font" under Event Toolkit → Story images to avoid this. [Privacy Policy](https://policies.google.com/privacy), [Google Fonts FAQ](https://developers.google.com/fonts/faq/privacy)

**Mastodon (optional).** Only when you enter a server and an access token and switch it on, the plugin connects to that Mastodon server: at the time of the weekly preview, on event days (if switched on), for a cancellation notice, or when an administrator clicks "Post the weekly preview now" or "Check connection". It sends the post text (event titles, dates, times and links to your site) and the story images. The terms and privacy policy of the server you use apply; see its "About" page.

**Bluesky (optional).** Only when you enter a handle and an app password and switch it on, the plugin connects to bsky.social (or the server you enter), provided by Bluesky Social PBC, at the same occasions as for Mastodon. It sends handle and app password to log in, then the post text and the story images. [Terms of Service](https://bsky.social/about/support/tos), [Privacy Policy](https://bsky.social/about/support/privacy-policy)

**Brevo (optional).** Only when you choose Brevo for direct sending and enter an API key, the plugin connects to api.brevo.com, provided by Sendinblue SAS (Brevo): at the time of the weekly preview it creates and sends a campaign with the newsletter (event titles, dates, times, venues, images and links to your site) to the list you entered; "Check connection" reads the name of the list, "Send a test mail" sends one mail to the test address. "Create in Brevo" under "Signup mails" sends the two signup mails (texts, colours, logo address, sender) to Brevo as templates; no subscriber data. "Create draft in Brevo" in the newsletter editor sends the newsletter (name, subject, preview text, HTML with the texts, images and links you entered, sender, list ID) to Brevo as campaign draft; nothing is sent to subscribers. [Terms of Use](https://www.brevo.com/legal/termsofuse/), [Privacy Policy](https://www.brevo.com/legal/privacypolicy/)

**Emailit (optional).** Only when you choose Emailit for direct sending and enter an API key, the plugin connects to api.emailit.com, provided by Emailit, at the same occasions as for Brevo, with the same content. [Terms](https://emailit.com/terms/), [Privacy Policy](https://emailit.com/privacy/)

**Google Rich Results Test.** The settings page contains a link to this Google tool. Clicking it opens the tool with the address of one of your event pages. Nothing is sent unless an administrator clicks the link.

**PayPal (donations).** The admin pages contain a donation link to PayPal (paypal.com), provided by PayPal (Europe) S.à r.l. et Cie, S.C.A. It only opens when an administrator clicks it; the plugin sends no data to PayPal and PayPal does not report back to your site. [User Agreement](https://www.paypal.com/legalhub/paypal/useragreement-full), [Privacy Statement](https://www.paypal.com/myaccount/privacy/privacyhub)

== Changelog ==

= 2.16.1 =
* Newsletter: the API key field says which of Brevo's three keys belongs there – the normal API key (starts with xkeysib-), not the SMTP key and not an MCP server key – and where to create it. A refused key now also names the MCP server key.

= 2.16.0 =
* New: newsletter editor – "Create draft in Brevo". With the Brevo API key of the page "Newsletter", the newsletter becomes a campaign draft in Brevo (subject, preview text, sender, list of the weekly newsletter, Brevo's unsubscribe link); clicking again updates the draft. Nothing is sent. For editors and administrators.

= 2.15.0 =
* New: newsletter editor (Share → Newsletters). Put a newsletter together from blocks – header, topic with picture, event from the programme, event list, text, highlight, check list, steps, link list, notice – with a live preview in the colours, fonts and logo of the website, and copy the HTML into any newsletter service. Saved newsletters can be used as templates.

= 2.14.0 =
* New: signup mails in the look of the weekly preview. Page "Newsletter" shows the confirmation mail (double opt-in) and the welcome mail with logo, colours, fonts and footer of the newsletter; download them as HTML for Brevo, or create and update both templates in Brevo with one click. Also available to AI agents as ability `etcf/get-optin-mails`.
* New: other plugins can use the Brevo API key saved in Event Toolkit through `etcf_brevo_api_key()`, e.g. a signup form with double opt-in. The key can be saved when direct sending is off; it never appears in the page source, REST answers or abilities.

= 2.13.1 =
* Newsletter: in the weekly preview (feed, Brevo, own mail) image and title of an event sit close together and there is a clear gap before the next event, so you see at once which title belongs to which image (same fix as 2.12.2).

= 2.13.0 =
* Several dates per event: a workshop offered on three days can be one post with a repeater field (ACPT or ACF Pro) holding the dates. Set it under "Dates field for several dates". Every date is an event of its own in the calendar feed, the weekly preview, story images and search engine markup; calendar links and the share button point to the next date. Without this setting nothing changes.
* New shortcode `[etcf_dates]` and Breakdance dynamic data (category "Event dates"): the next date as text, or the list of upcoming dates.

= 2.12.2 =
* Newsletter: in the weekly preview (feed, Brevo, own mail) image and title of an event sit close together and there is a clear gap before the next event, so you see at once which title belongs to which image.

= 2.12.1 =
* Story images: an event title that was a single long word ("Rattenschweinefest") came out as just "…" in lists like "New in the programme". Long words now shrink a little or are hyphenated, and are only shortened if there is no other way.

= 2.12.0 =
* Newsletter: the page shows who fetched the newsletter feed lately (service, time, issue or empty feed), so you see whether the RSS campaign of your service reads it at all.
* Newsletter: a Brevo API key is checked when saved. Passwords filled in by the browser and SMTP keys are refused with an explanation; an unusable saved key is shown as a warning.
* Secret fields (API key, tokens) no longer get saved passwords filled in by the browser.
* Guide "Brevo, sent directly": hint on Brevo's IP blocking ("Authorised IPs").

= 2.11.1 =
* Story images: the shadow of the polaroids is smooth, without visible steps on light backgrounds.

= 2.11.0 =
* Story images: featured images in landscape format are no longer cut off at the sides. The polaroid takes the format of the picture (wider and flatter, up to 3 : 1); square and portrait pictures stay square.

= 2.10.2 =
* Brevo guide: the editor preview leaves placeholders unfilled; subject with {item.TITLE} (single braces); manual sending to check the first mails. The Brevo template sets {item.TITLE} as subject.

= 2.10.1 =
* Newsletter: with a plain background colour, the frame around the mail is a slightly shifted tone of it, not the unused second background colour.
* Newsletter fonts: if Google Fonts lacks a weight of a font, the mail still gets the font (in its regular weights).

= 2.10.0 =
* Newsletter in the style of the website: the newsletter feed, the direct mails and the previews use the colours and fonts of the story images, with headings in capitals and letter spacing as chosen there. The feed content brings its own background, so it stays readable in any template.
* New: Brevo template. The page "Newsletter" offers a YAML file for the developer mode of the Brevo editor – logo or site name, the whole weekly preview, a button to the programme, legal notice, browser link and unsubscribe link – to copy or download.
* The preview on the page "Weekly preview" shows the mail as it will look.
* Fix: dark looks no longer give light text on a white mail.

= 2.9.0 =
* Telegram: both chat fields take the link you copy in Telegram, e.g. https://t.me/yourgroup, besides @name and the chat ID. Message links from a topic (t.me/c/…/topic/message) also fill in the topic. Invite links (t.me/+…) are refused with a hint, because they do not name the chat.

= 2.8.0 =
* Telegram: optional second chat. Every post (weekly preview, "Today", cancellations) goes there too, e.g. to a public announcement channel next to your group – with the same bot. Public channels also work with @channelname. If one chat fails, the other still gets the post and the status names the chat that failed.

= 2.7.0 =
* Story images: capitals and letter spacing of the headings follow the headings of your website (Breakdance global settings or theme.json), like the weight already did. From there you can go tighter or wider, choose capitals or upper and lower case, or no letter spacing at all. Saved settings with "no capitals" now follow the website too.

= 2.6.0 =
* Story images: new setting "Letter spacing of headings" – tighter (−1.5 %), normal or wider (+4 %), for any heading, in capitals or not. Capitals no longer get extra spacing by themselves; choose "Wider" to keep the earlier look.

= 2.5.1 =
* Story images of days that are over are deleted once a day; before, images stayed for three weeks.
* A new QR code of an event replaces the older files of that event instead of piling up after each update.

= 2.5.0 =
* The German translation ships with the plugin again and fills in whatever a language pack from translate.wordpress.org is missing, so the admin pages are always in one language: the one set in WordPress.
* Story images: "Tomorrow", "Today", the date and "Cancelled" get smaller in wide fonts (e.g. Syne in capitals) instead of being cut off.

= 2.4.1 =
* Fix: the settings page "Story images" works on phones and narrow windows again (settings and preview one below the other).

= 2.4.0 =
* Story images: more freedom in the look without a layout editor. Ready looks (Website, Classic, Paper, Night, Sunset, Mint, Poster), the first one from the colours of your theme or Breakdance.
* Story images: background in one colour, as gradient or a picture from the media library with an adjustable veil.
* Story images: headings and titles in capitals, with the letter spacing capitals need.
* Story images: live preview of unsaved settings (single event, "Today", weekly preview) with a contrast check of all texts. Grey info lines and the web address are adjusted automatically if they would get too weak.
* Story images: shadows of the polaroids now also fall correctly on gradients and pictures; titles on the polaroids stay dark with light text colours.

= 2.3.0 =
* All names the plugin uses now start with "etcf": settings, schedules, hooks, filters, shortcodes, abilities, CSS classes and the event IDs in calendar files.
* Shortcodes renamed: `[etcf_calendar_link]`, `[etcf_share_button]` and `[etcf_share_page]`. Please update them on your pages.
* Breakdance dynamic data fields renamed to `etcf_*`; select them again in elements that use calendar links.
* Abilities renamed to `etcf/list-events`, `etcf/get-event`, `etcf/get-weekly-preview` and `etcf/post-weekly-preview-to-telegram`.
* Translations now come from translate.wordpress.org; the plugin no longer ships language files.
* New: donations. Two weeks after setting up, the plugin asks once whether it makes your work easier and offers a donation link (PayPal). "Later" asks again after 30 days, "No, thanks" after 90. Those who do not want to wait can donate any time on the last tab, "Donate". Those who donated get a badge in the admin area. Every feature stays available either way.
* Instagram: connection through the Facebook Page (the plugin keeps the Page token, which does not expire). Also accepted: system user tokens of Meta's "API setup with Unified login" and Instagram tokens of older apps. Optional field for the Instagram account ID. New connection guide.
* Calendar links of an event (.ics, Google, Outlook) are empty once the event is over, so the calendar button disappears like the share button. The shortcode then returns nothing; in Breakdance, show the element only when the field is not empty. Filter `etcf_hide_past_calendar_links` to keep them.
* Telegram: the "Today" message can now also go out with notification sound (switch on the page "Telegram"; silent stays the default).

= 2.2.0 =
* New: page "Newsletter" with guides for Brevo, Mailchimp, MailerLite and other services, and direct sending through Brevo or Emailit.
* New: Mastodon and Bluesky: weekly preview, optional "Today" post, cancellation notice.
* New: cancelled and postponed events, read from a status field, in search engines, calendars, the weekly preview, texts and story images; one notice on Telegram, Mastodon and Bluesky.
* New: QR code of every event page (SVG and PNG).
* The overview shows newsletter, Mastodon and Bluesky.
* Story images: no bundled fonts any more. Without the website's fonts, a neutral font already on the server is used (DM Sans from Twenty Twenty-Two, or a system font). Neutral default colours.
* New: share button for event pages and share page for members on the website, without a login (shortcodes `[event_toolkit_share_button]` and `[event_toolkit_share_page]`).
* New: own menu item "Share" for everyone who may write posts, "Share today" first, and a "Share today" box on the dashboard. The settings of the story images moved to their own tab.
* Share page: one "Copy text" button (plain text for every messenger); "Share images and text" only on phones, with the images loaded in advance so the share sheet opens reliably; text only in browsers that cannot share images (Firefox on Android).

= 2.1.0 =
* New: story images (1080 × 1920) for the weekly preview and every event, in the fonts (including the heading weight) and colours of your website.
* New: Instagram stories through the official API: the weekly overview, and every event the day before and on the day.
* New: own admin menu "Event Toolkit" with an overview of the coming days and all channels.
* New: page "Share" with ready texts and images for WhatsApp, Signal and Instagram, and an optional reminder mail.
* New: optional silent "Today" message in Telegram on event days.
* New: newsletter feed optionally only in weeks in which an event was added.

= 2.0.0 =
* New name: Event Toolkit for Custom Fields. Replaces "Add to Calendar from Custom Fields" and "Event Digest for Telegram"; settings are taken over.
* New: weekly preview of upcoming and new events, shared by all channels.
* New: weekly preview as RSS feed for e-mail newsletters.
* New: weekly preview as Telegram post, with link preview and image of the next event.
* New: abilities for the WordPress Abilities API, so AI agents can read the events and the weekly preview.
* Settings page with tabs.
* Requires WordPress 6.9 or later.

= 1.1.0 =
* New: structured data (schema.org Event) for search engines on each event page.
* New: optional fields for doors time, ticket link and price, a default venue and the organizer.
* Without a description field or excerpt, the description uses the beginning of the post content (also in calendars).

= 1.0.0 =
* First public release.
