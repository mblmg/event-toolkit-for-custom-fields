// Tests of the newsletter renderer: node tests/mailing-render.test.js
'use strict';
const assert = require('assert');
const R = require('../assets/mailing-render.js');

const style = {
  colors: { outer: '#2b3150', card: '#15171f', ink: '#f3efe6', muted: '#b0aeaa', line: '#36373d', link: '#f5b942', button: '#f5b942', button_text: '#15171f', soft: '#342e24', accent: '#f5b942', footer: '#b0aeaa' },
  fonts: { heading: "'Manrope', Arial, sans-serif", text: "'Inter', Arial, sans-serif", weight: 800, caps: true, tracking: 0.02, css: 'https://fonts.googleapis.com/css2?family=Manrope:wght@800&display=swap' },
  logo: { url: 'https://example.org/logo.png', width: 120, height: 40 },
  site: 'Example & Co', home: 'https://example.org/', lang: 'de', notice: 'Verein e.V.\nHauptstr. 1', privacy: 'https://example.org/datenschutz/'
};
const cfg = { style, unsubscribe: { brevo: '{{ unsubscribe }}', mailchimp: '*|UNSUB|*', emailit: '{{unsubscribe_url}}' }, i18n: { headline: 'Überschrift', title: 'Titel', text: 'Text', topic: 'Thema mit Bild', missingSubject: 'Einstellungen: Betreff', unsubscribeLink: 'Hier abmelden', unsubscribeAsk: 'Keine Mails mehr?', privacy: 'Datenschutz' } };
let n = 0;
function test(name, fn) { fn(); n++; console.log('ok', n, name); }

const full = {
  subject: 'Dezember', preheader: 'Alles im Dezember', unsubscribe: 'brevo', footer: 'Weil du dich angemeldet hast.',
  blocks: [
    { type: 'header', kicker: 'Newsletter · Dezember', title: 'Hallo <script>', text: 'Erster<br><br>Zweiter <strong>fett</strong>' },
    { type: 'topic', image: { url: 'https://example.org/a.jpg', alt: 'Bild "A"' }, title: 'Thema', text: 'Mit <a href="https://example.org/x">Link</a>', button_text: 'Mehr', button_url: 'https://example.org/t' },
    { type: 'event', title: 'Jazz', details: 'Mo., 14. Dezember, 18:30 Uhr', text: '', button_text: 'Mehr erfahren', button_url: 'https://example.org/jazz/' },
    { type: 'events', title: 'Termine', items: [{ label: 'Lesung', meta: 'Di., 15. Dez.', url: 'https://example.org/l/' }] },
    { type: 'highlight', small: 'Zahl der Woche', big: '42', below: 'Besucher' },
    { type: 'checklist', items: ['eins', 'zwei'] },
    { type: 'steps', items: ['a', 'b', 'c'] },
    { type: 'links', items: [{ label: 'Programm', url: 'https://example.org/p/' }] },
    { type: 'notice', text: 'Achtung' },
    { type: 'unknown', text: 'x' }
  ]
};

test('complete newsletter has no missing fields', () => {
  const r = R.render(full, cfg);
  assert.deepStrictEqual(r.missing, []);
});
test('colours, fonts, logo and caps of the site are used', () => {
  const h = R.render(full, cfg).html;
  assert(h.includes('background:#2b3150'), 'outer');
  assert(h.includes('bgcolor="#15171f"'), 'card');
  assert(h.includes("font-family:'Manrope', Arial, sans-serif;font-weight:800"), 'heading font');
  assert(h.includes('text-transform:uppercase;letter-spacing:0.02em'), 'caps + tracking');
  assert(h.includes('bgcolor="#f5b942"') && h.includes('color:#15171f;text-decoration:none'), 'button');
  assert(h.includes('<img src="https://example.org/logo.png" width="120" height="40"'), 'logo');
  assert(h.includes('<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Manrope:wght@800&amp;display=swap">'), 'font css');
  assert(h.includes('lang="de"'));
});
test('text is escaped, formatting kept', () => {
  const h = R.render(full, cfg).html;
  assert(!h.includes('<script>'));
  assert(h.includes('Hallo &lt;script&gt;'));
  assert(h.includes('<strong>fett</strong>'));
  assert(h.includes('alt="Bild &quot;A&quot;"'));
  assert(h.includes('Example &amp; Co'));
  assert(/<a href="https:\/\/example.org\/x" target="_blank" style="color:#f5b942;/.test(h), 'link styled');
  // two paragraphs from double line break
  assert((h.match(/>Erster<\/p>/g) || []).length === 1);
});
test('unsubscribe placeholder per service, "#" in the preview', () => {
  assert(R.render(full, cfg).html.includes('href="{{ unsubscribe }}"'));
  assert(R.render(Object.assign({}, full, { unsubscribe: 'mailchimp' }), cfg).html.includes('href="*|UNSUB|*"'));
  assert(R.render(Object.assign({}, full, { unsubscribe: 'custom', unsubscribe_custom: '{$unsub}' }), cfg).html.includes('href="{$unsub}"'));
  assert(!R.render(full, cfg, { preview: true }).html.includes('{{ unsubscribe }}'));
});
test('custom placeholder empty is reported', () => {
  const r = R.render(Object.assign({}, full, { unsubscribe: 'custom', unsubscribe_custom: '' }), cfg);
  assert(r.missing.some(m => /Abmelde|unsub/i.test(m)));
});
test('footer: note, legal lines, privacy link', () => {
  const h = R.render(full, cfg).html;
  assert(h.includes('Weil du dich angemeldet hast.'));
  assert(h.includes('Verein e.V.<br>Hauptstr. 1'));
  assert(h.includes('href="https://example.org/datenschutz/"'));
});
test('preheader hidden at the start of the body', () => {
  const h = R.render(full, cfg).html;
  assert(/<body[^>]*><div style="display:none;[^"]*">Alles im Dezember/.test(h));
});
test('empty required fields: placeholder and list', () => {
  const r = R.render({ blocks: [{ type: 'header' }, { type: 'topic', button_text: 'Los' }, { type: 'links', items: [] }] }, cfg);
  assert(r.missing.includes('Einstellungen: Betreff'));
  assert(r.missing.some(m => m.startsWith('header: Überschrift')) || r.missing.some(m => m.includes('Überschrift')));
  assert(r.missing.some(m => m.includes('missingButtonUrl') || m.includes('button')));
  assert(r.html.includes('[Überschrift]'));
});
test('no logo: site name as text', () => {
  const r = R.render(full, Object.assign({}, cfg, { style: Object.assign({}, style, { logo: null }) }));
  assert(r.html.includes('>Example &amp; Co</span>'));
});
test('unknown block types are skipped, no blocks still a valid document', () => {
  assert(!R.render(full, cfg).html.includes('>x<'));
  const h = R.render({ subject: 'x', blocks: [] }, cfg).html;
  assert(h.startsWith('<!DOCTYPE html>') && h.endsWith('</html>'));
});
test('balanced tables', () => {
  const h = R.render(full, cfg).html;
  for (const tag of ['table', 'tr', 'td', 'p', 'a']) {
    const open = (h.match(new RegExp('<' + tag + '[\\s>]', 'g')) || []).length;
    const close = (h.match(new RegExp('</' + tag + '>', 'g')) || []).length;
    assert.strictEqual(open, close, tag);
  }
});
console.log('all ' + n + ' tests passed');
