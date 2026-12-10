/* Event Toolkit – newsletter editor in the admin (edit screen of the post type etcf_mailing) */
(function () {
  'use strict';

  var R = window.etcfMailingRender;
  var CFG = window.etcfMailing || {};
  var T = CFG.i18n || {};
  var EVENTS = CFG.events || [];
  var input = document.getElementById('etcf-mailing-data');
  var app = document.getElementById('etcf-mailing-app');
  if (!R || !input || !app) return;

  function t(key) { return T[key] || key; }
  function fmt(s) { var a = Array.prototype.slice.call(arguments, 1), n = 0; return String(s).replace(/%(\d\$)?[ds]/g, function (m, pos) { return a[pos ? parseInt(pos, 10) - 1 : n++]; }); }

  var state;
  try { state = JSON.parse(input.value) || {}; } catch (e) { state = {}; }
  state.blocks = Array.isArray(state.blocks) ? state.blocks : [];
  var urlPh = (CFG.style && CFG.style.home ? CFG.style.home : 'https://') + '…';

  /* ---------- blocks: fields [key, label, kind, placeholder] ---------- */
  var TYPES = {
    header: { fields: [
      ['kicker', 'kicker', 'line'],
      ['title', 'headline', 'line'],
      ['text', 'intro', 'rich']] },
    topic: { fields: [
      ['image', 'picture', 'image'],
      ['kicker', 'kickerOpt', 'line', 'kickerPh'],
      ['title', 'title', 'line'],
      ['text', 'text', 'rich'],
      ['button_text', 'buttonText', 'line', 'buttonTextPh'],
      ['button_url', 'buttonUrl', 'url']] },
    event: { fields: [
      ['ref', 'fromProgramme', 'event'],
      ['image', 'picture', 'image'],
      ['kicker', 'kickerOpt', 'line', 'kickerPh'],
      ['title', 'title', 'line'],
      ['details', 'details', 'line'],
      ['text', 'textOpt', 'rich'],
      ['button_text', 'buttonText', 'line', 'buttonTextPh'],
      ['button_url', 'buttonUrl', 'url']] },
    events: { fields: [
      ['title', 'headlineOpt', 'line'],
      ['items', 'dateList', 'eventlist']] },
    text: { fields: [
      ['title', 'headlineOpt', 'line'],
      ['text', 'text', 'rich'],
      ['button_text', 'buttonText', 'line', 'buttonTextPh'],
      ['button_url', 'buttonUrl', 'url']] },
    highlight: { fields: [
      ['kicker', 'kickerOpt', 'line'],
      ['small', 'small', 'line'],
      ['big', 'big', 'line'],
      ['below', 'below', 'line'],
      ['text', 'textOpt', 'rich']] },
    checklist: { fields: [
      ['title', 'headlineOpt', 'line'],
      ['items', 'points', 'richlist']] },
    steps: { fields: [
      ['title', 'headlineOpt', 'line'],
      ['items', 'stepList', 'richlist']] },
    links: { fields: [
      ['title', 'headlineOpt', 'line'],
      ['items', 'linkList', 'linklist']] },
    notice: { fields: [
      ['text', 'noticeText', 'rich']] }
  };
  // Without upcoming events the event blocks are not offered (existing ones stay editable).
  var OFFER = Object.keys(TYPES).filter(function (k) { return EVENTS.length || (k !== 'event' && k !== 'events'); });
  function label(type) { return t(type); }

  /* ---------- helpers ---------- */
  function el(tag, attrs, children) {
    var n = document.createElement(tag);
    if (attrs) Object.keys(attrs).forEach(function (k) {
      if (attrs[k] == null) return;
      if (k === 'class') n.className = attrs[k];
      else if (k === 'text') n.textContent = attrs[k];
      else if (k.slice(0, 2) === 'on') n.addEventListener(k.slice(2), attrs[k]);
      else n.setAttribute(k, attrs[k]);
    });
    (children || []).forEach(function (c) { if (c) n.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
    return n;
  }
  function escHtml(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;'); }
  function newId() { return Math.random().toString(36).slice(2, 9); }
  function findEvent(ref) { for (var i = 0; i < EVENTS.length; i++) if (String(EVENTS[i].ref) === String(ref)) return EVENTS[i]; return null; }

  // Reduces the content of a text field to the allowed markup (bold, italic, link, line break).
  function cleanRich(root, singleLine) {
    var out = '';
    function endsBr() { return /<br>$/.test(out); }
    function walk(node) {
      if (node.nodeType === 3) { out += escHtml(node.nodeValue.replace(/ /g, ' ')); return; }
      if (node.nodeType !== 1) return;
      var tag = node.nodeName;
      if (tag === 'BR') { if (!singleLine) out += '<br>'; return; }
      var block = /^(DIV|P|LI|UL|OL|H[1-6]|BLOCKQUOTE)$/.test(tag);
      if (block && !singleLine && out && !endsBr()) out += '<br>';
      var open = '', close = '';
      if (tag === 'B' || tag === 'STRONG' || (node.style && (node.style.fontWeight === 'bold' || +node.style.fontWeight >= 600))) { open = '<strong>'; close = '</strong>'; }
      else if (tag === 'I' || tag === 'EM') { open = '<em>'; close = '</em>'; }
      else if (tag === 'A' && node.getAttribute('href')) { open = '<a href="' + escHtml(node.getAttribute('href')) + '">'; close = '</a>'; }
      out += open;
      Array.prototype.forEach.call(node.childNodes, walk);
      out += close;
    }
    Array.prototype.forEach.call(root.childNodes, walk);
    return out.replace(/<(strong|em)><\/\1>/g, '').replace(/^(<br>)+|(<br>)+$/g, '').trim();
  }

  /* ---------- saving and preview ---------- */
  var timer;
  function serialize() { return JSON.stringify(state, function (k, v) { return k === '_id' || k === '_closed' ? undefined : v; }); }
  function changed() {
    input.value = serialize();
    clearTimeout(timer);
    timer = setTimeout(updatePreview, 250);
  }

  /* ---------- fields ---------- */
  function lineField(obj, key, placeholder, type) {
    return el('input', {
      type: type || 'text', class: 'widefat', value: obj[key] || '', placeholder: placeholder || '',
      oninput: function (e) { obj[key] = e.target.value; changed(); },
      onkeydown: function (e) { if (e.key === 'Enter') e.preventDefault(); }
    });
  }

  function richEditor(obj, key, singleLine, onChange) {
    var area = el('div', { class: 'etcf-ml-rich' + (singleLine ? ' is-line' : ''), contenteditable: 'true', role: 'textbox', 'aria-multiline': singleLine ? 'false' : 'true' });
    area.innerHTML = obj[key] || '';
    function sync() { obj[key] = cleanRich(area, singleLine); (onChange || changed)(); }
    area.addEventListener('input', sync);
    area.addEventListener('paste', function (e) {
      e.preventDefault();
      var text = (e.clipboardData || window.clipboardData).getData('text/plain');
      if (singleLine) text = text.replace(/\s*\n\s*/g, ' ');
      document.execCommand('insertText', false, text);
    });
    function cmd(name, val) { area.focus(); document.execCommand(name, false, val); sync(); }
    function askLink() {
      var sel = window.getSelection();
      if (!sel || sel.isCollapsed || !area.contains(sel.anchorNode)) { window.alert(t('selectFirst')); return; }
      var range = sel.getRangeAt(0);
      var url = window.prompt(t('linkAddress'), 'https://');
      area.focus();
      sel.removeAllRanges(); sel.addRange(range);
      if (!url || url === 'https://') return;
      cmd('createLink', url.trim());
    }
    area.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && singleLine) { e.preventDefault(); return; }
      var mod = e.ctrlKey || e.metaKey;
      if (mod && !e.altKey && (e.key === 'k' || e.key === 'K')) { e.preventDefault(); if (e.shiftKey) cmd('unlink'); else askLink(); }
    });
    function tool(title, content, fn) {
      return el('button', { type: 'button', class: 'button button-small', tabindex: '-1', title: title, 'aria-label': title, onmousedown: function (e) { e.preventDefault(); fn(); } }, [content]);
    }
    var bar = el('div', { class: 'etcf-ml-toolbar' }, [
      tool(t('bold'), el('strong', { text: t('boldKey') }), function () { cmd('bold'); }),
      tool(t('italic'), el('em', { text: t('italicKey') }), function () { cmd('italic'); }),
      tool(t('linkTitle'), t('link'), askLink),
      tool(t('unlinkTitle'), t('unlink'), function () { cmd('unlink'); })
    ]);
    return el('div', { class: 'etcf-ml-richwrap' }, [bar, area]);
  }

  function imageField(obj, key) {
    var wrap = el('div', { class: 'etcf-ml-image' });
    function draw() {
      wrap.innerHTML = '';
      var img = obj[key];
      if (img && img.url) {
        wrap.appendChild(el('img', { src: img.url, alt: '' }));
        if (/\.(webp|avif)(\?|$)/i.test(img.url)) wrap.appendChild(el('p', { class: 'etcf-ml-warn', text: t('webp') }));
        wrap.appendChild(el('label', { class: 'etcf-ml-field' }, [el('span', { text: t('alt') }), lineField(img, 'alt', t('altPh'))]));
      }
      wrap.appendChild(el('div', { class: 'etcf-ml-row' }, [
        el('button', { type: 'button', class: 'button', onclick: pick }, [img && img.url ? t('changePicture') : t('choosePicture')]),
        img && img.url ? el('button', { type: 'button', class: 'button-link etcf-ml-del', onclick: function () { delete obj[key]; changed(); draw(); } }, [t('removePicture')]) : null
      ]));
    }
    function pick() {
      var frame = wp.media({ title: t('pictureFor'), button: { text: t('use') }, library: { type: 'image' }, multiple: false });
      frame.on('select', function () {
        var a = frame.state().get('selection').first().toJSON();
        // A size at least 1000 px wide (sharp on retina screens), else the original.
        var sizes = a.sizes || {}, best = null;
        Object.keys(sizes).forEach(function (k) {
          var s = sizes[k];
          if (s.width >= 1000 && (!best || s.width < best.width)) best = s;
        });
        obj[key] = { id: a.id, url: best ? best.url : a.url, alt: a.alt || '' };
        changed(); draw();
      });
      frame.open();
    }
    draw();
    return wrap;
  }

  // Event block: choosing an event copies its data into the fields (stays editable).
  function eventField(b) {
    if (!EVENTS.length) return el('p', { class: 'etcf-ml-note', text: t('noEvents') });
    var sel = el('select', { class: 'etcf-ml-eventselect' }, [el('option', { value: '', text: t('chooseEvent') })].concat(EVENTS.map(function (ev) {
      var o = el('option', { value: ev.ref, text: ev.date + ' – ' + ev.title });
      if (String(b.ref) === String(ev.ref)) o.selected = true;
      return o;
    })));
    sel.addEventListener('change', function () {
      var ev = findEvent(sel.value);
      b.ref = sel.value;
      if (ev) {
        b.title = ev.title;
        b.details = ev.details;
        b.button_url = ev.url;
        if (!b.button_text) b.button_text = t('moreInfo');
        if (ev.summary && !b.text) b.text = escHtml(ev.summary);
        if (ev.image) b.image = { id: ev.image.id, url: ev.image.url, alt: ev.image.alt || '' }; else delete b.image;
      }
      changed(); redrawBlock(b);
    });
    return el('div', { class: 'etcf-ml-eventpick' }, [sel]);
  }

  function listField(obj, key, kind) {
    var wrap = el('div', { class: 'etcf-ml-list' });
    if (!Array.isArray(obj[key])) obj[key] = [];
    var linkish = kind === 'linklist' || kind === 'eventlist';
    function focusRow(i, sel) {
      var row = wrap.querySelectorAll('.etcf-ml-listrow')[i];
      var f = row ? row.querySelector(sel || 'input,[contenteditable]') : wrap.querySelector('.etcf-ml-addrow');
      if (f) f.focus();
    }
    function moveRow(i, d) {
      var arr = obj[key], j = i + d;
      if (j < 0 || j >= arr.length) return;
      arr.splice(j, 0, arr.splice(i, 1)[0]); changed(); draw(); focusRow(j);
    }
    function draw() {
      wrap.innerHTML = '';
      var arr = obj[key];
      arr.forEach(function (item, i) {
        var main;
        if (linkish) {
          var parts = [lineField(item, 'label', t('linkText'))];
          if (kind === 'eventlist') parts.push(lineField(item, 'meta', t('linkMeta')));
          parts.push(lineField(item, 'url', urlPh, 'url'));
          main = el('div', { class: 'etcf-ml-linkitem' + (kind === 'eventlist' ? ' has-meta' : '') }, parts);
          parts[0].setAttribute('aria-label', t('row') + ' ' + (i + 1) + ': ' + t('linkText'));
          parts[parts.length - 1].setAttribute('aria-label', t('row') + ' ' + (i + 1) + ': ' + t('address'));
          if (kind === 'eventlist') parts[1].setAttribute('aria-label', t('row') + ' ' + (i + 1) + ': ' + t('linkMeta'));
        } else {
          var holder = { v: item };
          main = richEditor(holder, 'v', true, function () { arr[i] = holder.v; changed(); });
          main.querySelector('.etcf-ml-rich').setAttribute('aria-label', t('row') + ' ' + (i + 1));
        }
        var row = el('div', { class: 'etcf-ml-listrow' }, [
          el('span', { class: 'etcf-ml-num', text: String(i + 1), 'aria-hidden': 'true' }),
          main,
          el('div', { class: 'etcf-ml-mini' }, [
            el('button', { type: 'button', class: 'button button-small', tabindex: '-1', title: t('moveUp'), disabled: i === 0 ? 'disabled' : null, onclick: function () { moveRow(i, -1); } }, ['↑']),
            el('button', { type: 'button', class: 'button button-small', title: t('removeRow') + ' ' + (i + 1), 'aria-label': t('removeRow') + ' ' + (i + 1), onclick: function () {
              arr.splice(i, 1); changed(); draw(); focusRow(Math.min(i, arr.length - 1));
            } }, ['✕'])
          ])
        ]);
        row.addEventListener('keydown', function (e) {
          if (e.altKey && (e.key === 'ArrowUp' || e.key === 'ArrowDown')) { e.preventDefault(); e.stopPropagation(); moveRow(i, e.key === 'ArrowUp' ? -1 : 1); }
        });
        wrap.appendChild(row);
      });
      var buttons = [el('button', { type: 'button', class: 'button button-small etcf-ml-addrow', onclick: function () {
        arr.push(linkish ? { label: '', url: '' } : ''); changed(); draw(); focusRow(arr.length - 1);
      } }, [linkish ? t('addLink') : t('addRow')])];
      if (kind === 'eventlist') {
        buttons.push(el('button', { type: 'button', class: 'button button-small', onclick: function () {
          var have = arr.map(function (x) { return x.url; });
          EVENTS.filter(function (ev) { return have.indexOf(ev.url) < 0; }).slice(0, 5).forEach(function (ev) {
            arr.push({ label: ev.title, meta: ev.details, url: ev.url });
          });
          // Empty rows from the start are replaced.
          obj[key] = arr.filter(function (x) { return x.label || x.url; });
          arr = obj[key];
          changed(); draw();
        } }, [t('addNext')]));
      }
      wrap.appendChild(el('div', { class: 'etcf-ml-row' }, buttons));
    }
    draw();
    return wrap;
  }

  var fieldNo = 0;
  function field(obj, f) {
    var key = f[0], text = t(f[1]), kind = f[2], ph = f[3] ? t(f[3]) : '', control, lid = 'etcf-ml-l' + (++fieldNo);
    if (kind === 'line') control = lineField(obj, key, ph);
    else if (kind === 'url') control = lineField(obj, key, urlPh, 'url');
    else if (kind === 'rich') control = richEditor(obj, key, false);
    else if (kind === 'image') control = imageField(obj, key);
    else if (kind === 'event') control = eventField(obj);
    else control = listField(obj, key, kind);
    var group = kind === 'richlist' || kind === 'linklist' || kind === 'eventlist';
    var target = control.matches && control.matches('input,[contenteditable],select') ? control : control.querySelector && control.querySelector('.etcf-ml-rich,select');
    if (target && !group && kind !== 'image') target.setAttribute('aria-labelledby', lid);
    return el('div', { class: 'etcf-ml-field', role: group ? 'group' : null, 'aria-labelledby': group ? lid : null }, [el('span', { class: 'etcf-ml-label', id: lid, text: text }), control]);
  }

  /* ---------- layout ---------- */
  var blocksBox, previewFrame, missingBox, widthMode = 'mobile';
  var FOCUSABLE = 'button:not([tabindex="-1"]),input,select,[contenteditable="true"]';

  // Remembers which field of the block had the focus, to restore it after redrawing.
  function focusPath(card) {
    var a = document.activeElement;
    if (!card || !card.contains(a)) return -1;
    return Array.prototype.indexOf.call(card.querySelectorAll(FOCUSABLE), a);
  }
  function focusBlock(i, idx) {
    var card = blocksBox.children[i];
    if (!card) { var add = document.querySelector('.etcf-ml-addgrid .button'); if (add) add.focus(); return; }
    var list = card.querySelectorAll(FOCUSABLE);
    if (list.length) (list[idx] || list[0]).focus();
  }
  function redrawBlock(b) {
    var i = state.blocks.indexOf(b);
    if (i < 0) return;
    var idx = focusPath(blocksBox.children[i]);
    blocksBox.replaceChild(blockCard(b, i), blocksBox.children[i]);
    if (idx >= 0) focusBlock(i, idx);
  }
  function blockCard(b, i) {
    var name = label(b.type);
    var card = el('div', { class: 'etcf-ml-block' + (b._closed ? ' is-closed' : ''), role: 'group', 'aria-label': fmt(t('blockN'), i + 1, name) });
    card.addEventListener('keydown', function (e) {
      if (e.altKey && (e.key === 'ArrowUp' || e.key === 'ArrowDown')) { e.preventDefault(); move(i, e.key === 'ArrowUp' ? -1 : 1, focusPath(card)); }
    });
    card.appendChild(el('div', { class: 'etcf-ml-blockhead' }, [
      el('button', { type: 'button', class: 'etcf-ml-toggle', 'aria-expanded': b._closed ? 'false' : 'true', onclick: function () { b._closed = !b._closed; drawBlocks(); focusBlock(i, 0); } }, [
        el('span', { class: 'dashicons dashicons-arrow-' + (b._closed ? 'right' : 'down') + '-alt2' }),
        el('strong', { text: name }),
        el('span', { class: 'etcf-ml-summary', text: summary(b) })
      ]),
      el('div', { class: 'etcf-ml-mini' }, [
        el('button', { type: 'button', class: 'button button-small', tabindex: '-1', title: t('moveUp'), disabled: i === 0 ? 'disabled' : null, onclick: function () { move(i, -1, 0); } }, ['↑']),
        el('button', { type: 'button', class: 'button button-small', tabindex: '-1', title: t('moveDown'), disabled: i === state.blocks.length - 1 ? 'disabled' : null, onclick: function () { move(i, 1, 0); } }, ['↓']),
        el('button', { type: 'button', class: 'button button-small', title: t('duplicateLabel'), 'aria-label': t('duplicateLabel') + ': ' + name, onclick: function () {
          var copy = JSON.parse(serializeBlock(b)); copy._id = newId(); state.blocks.splice(i + 1, 0, copy); changed(); drawBlocks(); focusBlock(i + 1, 0);
        } }, [t('duplicate')]),
        el('button', { type: 'button', class: 'button button-small etcf-ml-del', 'aria-label': t('delete') + ': ' + name, onclick: function () {
          if (window.confirm(fmt(t('deleteConfirm'), name))) { state.blocks.splice(i, 1); changed(); drawBlocks(); focusBlock(i, 0); }
        } }, [t('delete')])
      ])
    ]));
    if (!b._closed) card.appendChild(el('div', { class: 'etcf-ml-blockbody' }, TYPES[b.type].fields.map(function (f) { return field(b, f); })));
    return card;
  }
  function serializeBlock(b) { return JSON.stringify(b, function (k, v) { return k === '_id' || k === '_closed' ? undefined : v; }); }
  function drawBlocks() {
    blocksBox.innerHTML = '';
    state.blocks.forEach(function (b, i) {
      if (!b._id) b._id = newId();
      if (!TYPES[b.type]) return;
      blocksBox.appendChild(blockCard(b, i));
    });
  }
  function summary(b) {
    var s = b.title || b.big || (b.text || '').replace(/<[^>]+>/g, ' ') || '';
    s = String(s).replace(/&amp;/g, '&').replace(/\s+/g, ' ').trim();
    return s ? '– ' + (s.length > 50 ? s.slice(0, 50) + '…' : s) : '';
  }
  function move(i, d, idx) {
    var j = i + d;
    if (j < 0 || j >= state.blocks.length) return;
    var b = state.blocks.splice(i, 1)[0]; state.blocks.splice(j, 0, b); changed(); drawBlocks();
    focusBlock(j, idx < 0 ? 0 : idx);
  }
  function addBlock(type) {
    var b = { type: type, _id: newId() };
    if (type === 'checklist' || type === 'steps') b.items = ['', ''];
    if (type === 'links') b.items = [{ label: '', url: '' }];
    if (type === 'events') b.items = EVENTS.slice(0, 5).map(function (ev) { return { label: ev.title, meta: ev.details, url: ev.url }; });
    state.blocks.push(b); changed(); drawBlocks();
    var last = blocksBox.lastElementChild;
    if (last) { last.scrollIntoView({ behavior: 'smooth', block: 'center' }); var f = last.querySelector('.etcf-ml-blockbody input,.etcf-ml-blockbody select,.etcf-ml-blockbody [contenteditable]'); if (f) f.focus({ preventScroll: true }); }
  }

  function copyText(text, btn) {
    function done() { var o = btn.textContent; btn.textContent = t('copied'); setTimeout(function () { btn.textContent = o; }, 1600); }
    function fallback() {
      var ta = el('textarea', { style: 'position:fixed;left:-9999px;top:0' }); ta.value = text; document.body.appendChild(ta); ta.select();
      try { if (document.execCommand('copy')) done(); else window.prompt(t('copyManually'), text); } catch (e) { window.prompt(t('copyManually'), text); }
      ta.remove();
    }
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(text).then(done, fallback); else fallback();
  }

  function settings() {
    var services = [['brevo', 'Brevo – {{ unsubscribe }}'], ['mailchimp', 'Mailchimp – *|UNSUB|*'], ['mailerlite', 'MailerLite – {$unsubscribe}'], ['cleverreach', 'CleverReach – {UNSUBSCRIBE}'], ['emailit', 'Emailit – {{unsubscribe_url}}'], ['custom', t('unsubOwn')]];
    var own = el('div', { class: 'etcf-ml-field' }, [el('span', { class: 'etcf-ml-label', text: t('unsubOwnLabel') }), lineField(state, 'unsubscribe_custom', t('unsubOwnPh'))]);
    var unsubSel = el('select', { class: 'widefat', onchange: function (e) { state.unsubscribe = e.target.value; own.hidden = state.unsubscribe !== 'custom'; changed(); } },
      services.map(function (o) { var opt = el('option', { value: o[0], text: o[1] }); if ((state.unsubscribe || 'brevo') === o[0]) opt.selected = true; return opt; }));
    own.hidden = state.unsubscribe !== 'custom';

    var pre = lineField(state, 'preheader', t('preheaderPh'));
    var count = el('span', { class: 'etcf-ml-count' });
    function cnt() { var n = (state.preheader || '').length; count.textContent = fmt(t('chars'), n) + (n > 90 ? ' – ' + t('charsLong') : ''); }
    pre.addEventListener('input', cnt); cnt();

    function copyRow(control, key) {
      return el('div', { class: 'etcf-ml-row' }, [control, el('button', { type: 'button', class: 'button', onclick: function (e) { copyText(state[key] || '', e.currentTarget); } }, [t('copy')])]);
    }
    return el('div', { class: 'etcf-ml-settings' }, [
      el('div', { class: 'etcf-ml-field' }, [el('span', { class: 'etcf-ml-label', text: t('subject') }), copyRow(lineField(state, 'subject', t('subjectPh')), 'subject')]),
      el('div', { class: 'etcf-ml-field' }, [el('span', { class: 'etcf-ml-label', text: t('preheader') }), copyRow(pre, 'preheader'), count]),
      el('details', { class: 'etcf-ml-more' }, [
        el('summary', { text: t('footerAndUnsub') }),
        el('div', { class: 'etcf-ml-field' }, [el('span', { class: 'etcf-ml-label', text: t('footerNote') }), lineField(state, 'footer')]),
        el('div', { class: 'etcf-ml-field' }, [el('span', { class: 'etcf-ml-label', text: t('unsubFor') }), unsubSel]),
        own
      ])
    ]);
  }

  function mailHtml() { return R.render(state, CFG).html; }

  function preview() {
    previewFrame = el('iframe', { class: 'etcf-ml-frame', title: t('previewTitle'), tabindex: '-1', sandbox: 'allow-same-origin' });
    missingBox = el('div', { class: 'etcf-ml-missing', 'aria-live': 'polite' });
    var frameWrap = el('div', { class: 'etcf-ml-framewrap is-mobile' }, [previewFrame]);
    function modeBtn(mode, text) {
      return el('button', { type: 'button', class: 'button button-small' + (widthMode === mode ? ' button-primary' : ''), 'aria-pressed': widthMode === mode ? 'true' : 'false', onclick: function (e) {
        widthMode = mode; frameWrap.className = 'etcf-ml-framewrap is-' + mode;
        Array.prototype.forEach.call(e.currentTarget.parentNode.children, function (b) { b.classList.remove('button-primary'); b.setAttribute('aria-pressed', 'false'); });
        e.currentTarget.classList.add('button-primary'); e.currentTarget.setAttribute('aria-pressed', 'true');
      } }, [text]);
    }
    return el('div', { class: 'etcf-ml-preview' }, [
      el('div', { class: 'etcf-ml-row etcf-ml-previewbar' }, [el('strong', { text: t('preview') }), el('span', { class: 'etcf-ml-modes' }, [modeBtn('mobile', t('mobile')), modeBtn('desktop', t('desktop'))])]),
      frameWrap,
      missingBox,
      el('div', { class: 'etcf-ml-export' }, [
        el('button', { type: 'button', class: 'button button-primary button-large', onclick: function (e) { copyText(mailHtml(), e.currentTarget); } }, [t('copyHtml')]),
        el('button', { type: 'button', class: 'button button-large', onclick: download }, [t('download')])
      ]),
      el('p', { class: 'description', text: t('howTo') }),
      brevoBox()
    ]);
  }

  /* ---------- Brevo draft ---------- */
  function brevoBox() {
    var B = CFG.brevo;
    if (!B) return null;
    var box = el('div', { class: 'etcf-ml-brevo' });
    var status = el('p', { class: 'etcf-ml-brevostatus', role: 'status', 'aria-live': 'polite', text: B.last || '' });
    if (B.problem) {
      box.appendChild(el('p', { class: 'etcf-ml-note' }, [B.problem + ' ', B.settings ? el('a', { href: B.settings, text: B.toSettings }) : null]));
      return box;
    }
    var btn = el('button', { type: 'button', class: 'button button-large etcf-ml-brevobtn', onclick: send }, [B.label]);
    function send() {
      // Brevo needs its own unsubscribe placeholder, whatever is chosen for copying.
      var mail = R.render(Object.assign({}, state, { unsubscribe: 'brevo' }), CFG);
      var body = new URLSearchParams();
      body.append('action', 'etcf_mailing_brevo');
      body.append('nonce', B.nonce);
      body.append('post_id', B.postId);
      body.append('name', (document.getElementById('title') || {}).value || '');
      body.append('subject', state.subject || '');
      body.append('preheader', state.preheader || '');
      body.append('data', serialize());
      body.append('html', mail.html);
      btn.disabled = true;
      status.className = 'etcf-ml-brevostatus';
      status.textContent = B.working;
      fetch(B.ajax, { method: 'POST', credentials: 'same-origin', body: body }).then(function (r) {
        return r.json().catch(function () { return { success: false, data: { message: B.failed + ' (HTTP ' + r.status + ')' } }; });
      }).then(function (res) {
        var ok = res && res.success;
        status.className = 'etcf-ml-brevostatus ' + (ok ? 'is-ok' : 'is-error');
        status.textContent = (res && res.data && res.data.message) || B.failed;
        if (ok) { B.campaign = res.data.id; btn.textContent = res.data.label; }
      }, function () {
        status.className = 'etcf-ml-brevostatus is-error';
        status.textContent = B.failed;
      }).then(function () { btn.disabled = false; });
    }
    box.appendChild(btn);
    box.appendChild(el('p', { class: 'description', text: B.hint }));
    box.appendChild(status);
    return box;
  }
  function download() {
    var title = (document.getElementById('title') || {}).value || 'newsletter';
    var name = title.toLowerCase().replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss').replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'newsletter';
    var blob = new Blob([mailHtml()], { type: 'text/html;charset=utf-8' });
    var a = el('a', { href: URL.createObjectURL(blob), download: name + '.html' });
    document.body.appendChild(a); a.click(); setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
  }

  function updatePreview() {
    var res = R.render(state, CFG, { preview: true });
    var y = 0;
    try { y = previewFrame.contentWindow.scrollY; } catch (e) { /* noop */ }
    previewFrame.onload = function () {
      try {
        previewFrame.contentWindow.scrollTo(0, y);
        Array.prototype.forEach.call(previewFrame.contentDocument.querySelectorAll('a'), function (a) { a.setAttribute('tabindex', '-1'); });
      } catch (e) { /* noop */ }
    };
    previewFrame.srcdoc = res.html;
    missingBox.innerHTML = '';
    if (res.missing.length) {
      missingBox.appendChild(el('p', {}, [el('strong', { text: t('stillEmpty') + ' ' }), res.missing.join(' · ')]));
      missingBox.hidden = false;
    } else missingBox.hidden = true;
  }

  /* ---------- start ---------- */
  app.innerHTML = '';
  blocksBox = el('div', { class: 'etcf-ml-blocks' });
  var addBar = el('div', { class: 'etcf-ml-add' }, [el('span', { class: 'etcf-ml-label', text: t('addBlock') }),
    el('div', { class: 'etcf-ml-addgrid' }, OFFER.map(function (k) {
      return el('button', { type: 'button', class: 'button', 'data-type': k, title: t(k + 'Hint'), onclick: function () { addBlock(k); } }, [el('strong', { text: label(k) }), el('small', { text: t(k + 'Hint') })]);
    }))]);
  app.appendChild(el('div', { class: 'etcf-ml-grid' }, [
    el('div', { class: 'etcf-ml-editor' }, [settings(), blocksBox, addBar, el('p', { class: 'etcf-ml-keys', text: t('keys') })]),
    preview()
  ]));
  drawBlocks();
  changed();
  updatePreview();

  // Tab in the title jumps to the subject instead of the save box in the sidebar.
  var titleField = document.getElementById('title');
  var firstField = app.querySelector('.etcf-ml-settings input');
  if (titleField && firstField) {
    titleField.addEventListener('keydown', function (e) { if (e.key === 'Tab' && !e.shiftKey) { e.preventDefault(); e.stopImmediatePropagation(); firstField.focus(); } });
    firstField.addEventListener('keydown', function (e) { if (e.key === 'Tab' && e.shiftKey) { e.preventDefault(); titleField.focus(); } });
  }
  // After the last button of the preview, Tab goes to the save box.
  var lastExport = app.querySelector('.etcf-ml-export .button:last-child');
  var publish = document.getElementById('publish') || document.getElementById('save-post');
  if (lastExport && publish) lastExport.addEventListener('keydown', function (e) { if (e.key === 'Tab' && !e.shiftKey) { e.preventDefault(); publish.focus(); } });

  // Send the latest state when saving (without helper fields).
  var form = document.getElementById('post');
  if (form) form.addEventListener('submit', function () { input.value = serialize(); });
})();
