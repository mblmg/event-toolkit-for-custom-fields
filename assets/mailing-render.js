/**
 * Event Toolkit – newsletter editor: builds the mail HTML from the blocks of a newsletter and the
 * style of the website (colours, fonts, logo from ETCF_Mailing_Editor::style()).
 * Table layout 600 px, all styles inline, hidden preheader, button as table cell (Outlook).
 * Runs in the browser (window.etcfMailingRender) and in Node (module.exports, for the tests).
 */
(function (root) {
  'use strict';

  var missing, S, C, F, T;

  function esc(s) {
    return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }
  function str(v) { return String(v == null ? '' : v).trim(); }
  function t(key) { return (T && T[key]) || key; }
  function fmt(s, n) { return String(s).replace(/%(1\$)?[ds]/, n); }

  // Required field: empty → placeholder in brackets, and the field goes into "missing".
  function req(value, label, where) {
    var v = str(value);
    if (!v || v === '<br>') { missing.push(where + ': ' + label); return '[' + esc(label) + ']'; }
    return null;
  }
  function plain(value, label, where) { var r = req(value, label, where); return r !== null ? r : esc(str(value)); }

  /* ---------- style ---------- */
  function headingCss(size) {
    var css = 'font-family:' + F.heading + ';font-weight:' + (F.weight || 700) + ';color:' + C.ink + ';font-size:' + size + ';';
    if (F.caps) css += 'text-transform:uppercase;';
    if (Math.abs(+F.tracking || 0) >= 0.001) css += 'letter-spacing:' + (+F.tracking) + 'em;';
    return css;
  }
  function textCss(size) { return 'font-family:' + F.text + ';font-size:' + (size || '16px') + ';line-height:1.55;color:' + C.ink + ';'; }

  // Formatted text (only strong/em/a/br from the editor) → inline styles.
  function richInline(html) {
    return String(html || '')
      .replace(/<b>/gi, '<strong>').replace(/<\/b>/gi, '</strong>')
      .replace(/<i>/gi, '<em>').replace(/<\/i>/gi, '</em>')
      .replace(/<a\s+href="([^"]*)"[^>]*>/gi, function (m, href) {
        return '<a href="' + href + '" target="_blank" style="color:' + C.link + ';text-decoration:underline;">';
      });
  }
  // Two line breaks in a row separate paragraphs.
  function paragraphs(html) {
    var s = String(html || '').replace(/(<br\s*\/?>\s*){2,}/gi, '\n\n').trim();
    return s.split(/\n\n+/).map(function (x) { return x.replace(/^(<br\s*\/?>)+|(<br\s*\/?>)+$/gi, '').trim(); }).filter(Boolean);
  }
  function p(html, last, size) { return '<p style="margin:0 0 ' + (last ? '0' : '16px') + ';' + textCss(size) + '">' + html + '</p>'; }
  function richParas(html, label, where, opt) {
    opt = opt || {};
    var r = opt.optional ? null : req(html, label, where);
    if (r !== null) return p(r, opt.last);
    var ps = paragraphs(html);
    return ps.map(function (x, i) { return p(richInline(x), opt.last && i === ps.length - 1); }).join('');
  }
  function h1(html) { return '<h1 class="etcf-h1" style="margin:0 0 14px;' + headingCss('28px') + 'line-height:1.2;">' + html + '</h1>'; }
  function h2(html, margin) { return '<h2 style="margin:' + (margin || '0 0 10px') + ';' + headingCss('22px') + 'line-height:1.25;">' + html + '</h2>'; }
  function kicker(html) { return '<p style="margin:0 0 6px;font-family:' + F.text + ';font-size:13px;font-weight:700;line-height:1.4;letter-spacing:0.04em;text-transform:uppercase;color:' + C.muted + ';">' + html + '</p>'; }
  function link(href, label, color) { return '<a href="' + esc(href) + '" target="_blank" style="color:' + (color || C.link) + ';text-decoration:underline;">' + label + '</a>'; }
  function table(inner, style) { return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="width:100%;border-collapse:separate;' + (style || '') + '">' + inner + '</table>'; }

  function button(href, label) {
    return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:8px 0 0;border-collapse:separate;"><tr>' +
      '<td align="center" bgcolor="' + C.button + '" style="background:' + C.button + ';border-radius:4px;">' +
      '<a href="' + esc(href) + '" target="_blank" style="display:inline-block;padding:12px 24px;font-family:' + F.text + ';font-size:16px;font-weight:bold;line-height:1.2;color:' + C.button_text + ';text-decoration:none;border-radius:4px;">' + label + '</a>' +
      '</td></tr></table>';
  }
  function optButton(b, where) {
    var label = str(b.button_text), url = str(b.button_url);
    if (!label && !url) return '';
    if (!label) missing.push(where + ': ' + t('missingButtonText'));
    if (!url) missing.push(where + ': ' + t('missingButtonUrl'));
    return button(url || '#', label ? esc(label) : '[' + esc(t('missingButtonText')) + ']');
  }
  function picture(img, href) {
    if (!img || !img.url) return '';
    var tag = '<img src="' + esc(img.url) + '" width="536" alt="' + esc(img.alt || '') + '" style="display:block;width:100%;max-width:536px;height:auto;border:0;border-radius:4px;">';
    if (str(href)) tag = '<a href="' + esc(href) + '" target="_blank">' + tag + '</a>';
    return '<div style="margin:0 0 16px;">' + tag + '</div>';
  }
  function items(list) {
    return (list || []).filter(function (x) { return x && str(typeof x === 'string' ? x : (x.label || x.url || '')); });
  }
  function softBox(inner, extra) {
    return table('<tr><td bgcolor="' + C.soft + '" style="background:' + C.soft + ';border-radius:6px;' + (extra || 'padding:16px 18px;') + '">' + inner + '</td></tr>');
  }
  // Rows with an arrow (link list, event list).
  function arrowRows(rows) {
    return table(rows.map(function (r, i) {
      var top = i ? 'border-top:1px solid ' + C.line + ';' : '';
      return '<tr><td style="' + top + '"><a href="' + esc(r.url) + '" target="_blank" style="display:block;padding:14px 4px;text-decoration:none;color:' + C.ink + ';">' +
        table('<tr><td style="font-family:' + F.text + ';font-size:16px;line-height:1.35;color:' + C.ink + ';"><strong style="color:' + C.ink + ';">' + r.label + '</strong>' +
          (r.meta ? '<br><span style="font-size:14px;color:' + C.muted + ';">' + r.meta + '</span>' : '') + '</td>' +
          '<td align="right" width="28" style="font-family:Arial,sans-serif;font-size:22px;line-height:1;color:' + C.link + ';">&rarr;</td></tr>') +
        '</a></td></tr>';
    }).join(''), 'margin:4px 0 0;');
  }

  /* ---------- blocks ---------- */
  var BLOCKS = {
    header: function (b, w) {
      return (str(b.kicker) ? kicker(esc(b.kicker)) : '') +
        h1(plain(b.title, t('headline'), w)) +
        richParas(b.text, t('intro'), w, { optional: true, last: true });
    },
    topic: function (b, w) {
      var hasButton = str(b.button_text) || str(b.button_url);
      return picture(b.image, b.button_url) +
        (str(b.kicker) ? kicker(esc(b.kicker)) : '') +
        h2(plain(b.title, t('title'), w)) +
        richParas(b.text, t('text'), w, { last: !hasButton }) +
        optButton(b, w);
    },
    event: function (b, w) {
      var hasButton = str(b.button_text) || str(b.button_url);
      return picture(b.image, b.button_url) +
        (str(b.kicker) ? kicker(esc(b.kicker)) : '') +
        h2(plain(b.title, t('title'), w), '0 0 4px') +
        (str(b.details) ? p('<strong>' + esc(b.details) + '</strong>', !str(b.text) && !hasButton, '15px') : '') +
        richParas(b.text, t('text'), w, { optional: true, last: !hasButton }) +
        optButton(b, w);
    },
    text: function (b, w) {
      var hasButton = str(b.button_text) || str(b.button_url);
      return (str(b.title) ? h2(esc(b.title)) : '') +
        richParas(b.text, t('text'), w, { last: !hasButton }) +
        optButton(b, w);
    },
    highlight: function (b, w) {
      var box = '<div style="text-align:center;">' +
        (str(b.small) ? '<p style="margin:0 0 4px;font-family:' + F.text + ';font-size:14px;line-height:1.4;color:' + C.ink + ';">' + esc(b.small) + '</p>' : '') +
        '<p style="margin:0;' + headingCss('36px') + 'line-height:1.15;">' + plain(b.big, t('big'), w) + '</p>' +
        (str(b.below) ? '<p style="margin:6px 0 0;font-family:' + F.text + ';font-size:16px;line-height:1.4;color:' + C.ink + ';">' + esc(b.below) + '</p>' : '') +
        '</div>';
      var extra = paragraphs(b.text);
      return (str(b.kicker) ? kicker(esc(b.kicker)) : '') +
        softBox(box, 'padding:22px 16px;') +
        (extra.length ? '<div style="margin-top:16px;">' + extra.map(function (x, i) { return p(richInline(x), i === extra.length - 1); }).join('') + '</div>' : '');
    },
    checklist: function (b, w) {
      var list = items(b.items);
      if (!list.length) { missing.push(w + ': ' + t('missingItems')); list = ['[' + t('points') + ']']; }
      var rows = list.map(function (x, i) {
        var top = i ? 'border-top:1px solid ' + C.line + ';' : '';
        return '<tr><td valign="top" width="36" style="padding:12px 0 12px 2px;' + top + '"><div style="width:24px;height:24px;line-height:24px;border-radius:50%;background:' + C.soft + ';color:' + C.accent + ';text-align:center;font-family:Arial,sans-serif;font-size:14px;font-weight:700;">&#10003;</div></td>' +
          '<td valign="top" style="padding:13px 4px 12px 8px;' + top + textCss() + '">' + richInline(x) + '</td></tr>';
      }).join('');
      return (str(b.title) ? h2(esc(b.title)) : '') + table(rows);
    },
    steps: function (b, w) {
      var list = items(b.items);
      if (!list.length) { missing.push(w + ': ' + t('missingItems')); list = ['[' + t('stepList') + ']']; }
      var rows = list.map(function (x, i) {
        return '<tr><td valign="top" width="44" style="padding:0 12px 14px 0;"><div style="width:32px;height:32px;line-height:32px;border-radius:50%;background:' + C.button + ';color:' + C.button_text + ';text-align:center;font-family:' + F.heading + ';font-weight:' + (F.weight || 700) + ';font-size:16px;">' + (i + 1) + '</div></td>' +
          '<td valign="top" style="padding:5px 0 14px;' + textCss() + '">' + richInline(x) + '</td></tr>';
      }).join('');
      return (str(b.title) ? h2(esc(b.title)) : '') + table(rows, 'margin-top:6px;');
    },
    links: function (b, w) {
      var list = items(b.items);
      if (!list.length) { missing.push(w + ': ' + t('missingItems')); list = [{ label: '', url: '' }]; }
      return (str(b.title) ? h2(esc(b.title)) : '') + arrowRows(list.map(function (l, i) {
        if (!str(l.label)) missing.push(w + ': ' + fmt(t('missingLinkText'), i + 1));
        if (!str(l.url)) missing.push(w + ': ' + fmt(t('missingLinkUrl'), i + 1));
        return { url: str(l.url) || '#', label: str(l.label) ? esc(l.label) : '[' + esc(t('linkText')) + ']', meta: str(l.meta) ? esc(l.meta) : '' };
      }));
    },
    notice: function (b, w) {
      var r = req(b.text, t('noticeText'), w);
      var inner = r !== null ? r : paragraphs(b.text).map(richInline).join('<br><br>');
      return table('<tr><td bgcolor="' + C.soft + '" style="background:' + C.soft + ';border-left:4px solid ' + C.button + ';border-radius:4px;padding:16px 18px;' + textCss('15px') + '">' + inner + '</td></tr>');
    }
  };
  BLOCKS.events = BLOCKS.links;

  /**
   * @param {object} data   the newsletter (subject, preheader, footer, unsubscribe, blocks)
   * @param {object} cfg    style (ETCF_Mailing_Editor::style()), unsubscribe placeholders, i18n
   * @param {object} [opt]  preview: true → unsubscribe link "#"
   * @return {{html: string, missing: string[]}}
   */
  function render(data, cfg, opt) {
    data = data || {}; cfg = cfg || {}; opt = opt || {};
    missing = [];
    S = cfg.style || {};
    C = S.colors || {};
    F = S.fonts || {};
    T = cfg.i18n || {};

    var mode = data.unsubscribe || 'brevo';
    var unsub = mode === 'custom' ? str(data.unsubscribe_custom) : ((cfg.unsubscribe || {})[mode] || '');
    if (mode === 'custom' && !unsub) missing.push(t('missingUnsub'));
    if (!str(data.subject)) missing.push(t('missingSubject'));

    var counts = {}, blocks = (data.blocks || []).filter(function (b) { return b && BLOCKS[b.type]; });
    var body = blocks.map(function (b, i) {
      counts[b.type] = (counts[b.type] || 0) + 1;
      var where = t(b.type) + (counts[b.type] > 1 ? ' ' + counts[b.type] : '');
      var prev = blocks[i - 1];
      var line = prev && prev.type !== 'header' ? 'border-top:1px solid ' + C.line + ';' : '';
      var pad = (prev ? (line ? '24px' : '8px') : '20px') + ' 32px ' + (i === blocks.length - 1 ? '32px' : '24px');
      return '\n<!-- ' + esc(where) + ' -->\n<tr><td class="etcf-pad" bgcolor="' + C.card + '" style="background:' + C.card + ';padding:' + pad + ';">' +
        (line ? '<div style="' + line + 'height:0;line-height:0;font-size:0;margin:0 0 24px;">&nbsp;</div>' : '') +
        BLOCKS[b.type](b, where) + '</td></tr>';
    }).join('');
    if (!blocks.length) body = '<tr><td bgcolor="' + C.card + '" style="background:' + C.card + ';padding:20px 32px 32px;"></td></tr>';

    var logo = S.logo && S.logo.url
      ? '<img src="' + esc(S.logo.url) + '" width="' + (+S.logo.width || 80) + '" height="' + (+S.logo.height || 80) + '" alt="' + esc(S.site || '') + '" style="display:block;border:0;width:' + (+S.logo.width || 80) + 'px;height:auto;max-width:100%;">'
      : '<span style="' + headingCss('20px') + 'line-height:1.3;">' + esc(S.site || '') + '</span>';
    var home = S.home || '#';

    // Footer on the outer colour (as in the signup mails and the Brevo template).
    var fc = C.footer || C.muted;
    var notice = str(S.notice) || str(S.site);
    var lines = [];
    if (str(data.footer)) lines.push(esc(str(data.footer)));
    if (unsub) lines.push(esc(t('unsubscribeAsk')) + ' ' + link(opt.preview ? '#' : unsub, esc(t('unsubscribeLink')), fc) + '.');
    var legal = notice.split(/\n/).map(str).filter(Boolean).map(esc).join('<br>');
    var footer = '<tr><td align="center" style="padding:20px 32px 24px;font-family:' + F.text + ';font-size:13px;line-height:1.5;color:' + fc + ';text-align:center;">' +
      (lines.length ? '<p style="margin:0 0 12px;">' + lines.join('<br>') + '</p>' : '') +
      '<p style="margin:0;">' + legal + '</p>' +
      (S.privacy ? '<p style="margin:12px 0 0;">' + link(S.privacy, esc(t('privacy')), fc) + '</p>' : '') +
      '</td></tr>';

    var fonts = F.css ? '<link rel="stylesheet" href="' + esc(F.css) + '">' : '';
    var pre = str(data.preheader)
      ? '<div style="display:none;max-height:0;max-width:0;overflow:hidden;opacity:0;mso-hide:all;font-size:1px;line-height:1px;color:' + C.outer + ';">' + esc(data.preheader) + new Array(31).join('&#8199;&#847; ') + '</div>'
      : '';

    var html = '<!DOCTYPE html><html lang="' + esc(S.lang || 'en') + '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="x-apple-disable-message-reformatting">' +
      '<title>' + esc(str(data.subject) || S.site || '') + '</title>' + fonts +
      '<style>body{margin:0;padding:0;}@media (max-width:600px){.etcf-pad{padding-left:20px !important;padding-right:20px !important;}.etcf-h1{font-size:25px !important;}}</style></head>' +
      '<body style="margin:0;padding:0;background:' + C.outer + ';">' + pre +
      '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="' + C.outer + '" style="width:100%;background:' + C.outer + ';"><tr><td align="center" style="padding:24px 12px;">' +
      '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;">' +
      '<tr><td class="etcf-pad" bgcolor="' + C.card + '" style="background:' + C.card + ';padding:28px 32px 4px;"><a href="' + esc(home) + '" target="_blank" style="text-decoration:none;">' + logo + '</a></td></tr>' +
      body + '\n' + footer +
      '</table></td></tr></table></body></html>';

    return { html: html, missing: missing.slice() };
  }

  var api = { render: render, blocks: Object.keys(BLOCKS) };
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
  else root.etcfMailingRender = api;
})(this);
