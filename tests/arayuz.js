/**
 * Tarayıcı testi (Playwright). Önce kur.sh çalışmış olmalı. node arayuz.js
 * Ortam: KOK, PORT, GORUNTU (ekran görüntüsü klasörü).
 */
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');

const KOK = process.env.KOK || '/tmp/qrms-dk-test';
const SITE = 'http://127.0.0.1:' + (process.env.PORT || '8099');
const ADM = SITE + '/wp-admin/';
const GORUNTU = process.env.GORUNTU || KOK + '/goruntu';
const T = JSON.parse(fs.readFileSync(KOK + '/tohum.json'));
const MESAJ = 'Demo hesabı yalnızca görüntüleme içindir; değişiklik kaydedilmez.';
const sayfa = (s) => 'admin.php?page=' + s;

let hata = 0;
const bolum = (ad) => console.log('\n== ' + ad);
const denetle = (kosul, ad, ayrinti = '') => {
  if (!kosul) hata++;
  console.log((kosul ? '  GEÇTİ ' : '  KALDI ') + ad + (!kosul && ayrinti ? ' — ' + ayrinti : ''));
  return kosul;
};
const sql = (q) => execFileSync('mariadb', ['-uroot', '-S', KOK + '/db.sock', '-N', 'wp', '-e', q], { maxBuffer: 1 << 28 }).toString();

function dbOzet() {
  const tablolar = sql('SHOW TABLES').trim().split('\n').filter((t) => !/_(options|usermeta)$/.test(t));
  return sql('CHECKSUM TABLE ' + tablolar.join(',')) +
    sql("SELECT option_name, MD5(option_value) FROM wp_options WHERE option_name NOT LIKE '\\_transient\\_%' AND option_name NOT LIKE '\\_site\\_transient\\_%' AND option_name <> 'cron' ORDER BY option_name") +
    sql("SELECT user_id, meta_key, MD5(meta_value) FROM wp_usermeta WHERE meta_key NOT IN ('session_tokens','edit_rma_menu_item_per_page') ORDER BY umeta_id");
}

const konsol = [];   // demo'da kabul edilmeyen konsol hataları
const agNotu = [];   // 403 alan istekler
const cekirdekNotu = new Set();
let onayKutusu = 0;

/** QR ve PDF kitaplıkları cdnjs'ten gelir; curl ile alınıp verilir. Diğer dış adresler boş döner. */
function disKaynak(url) {
  if (!url.startsWith('https://cdnjs.cloudflare.com/')) return { status: 200, body: '' };
  const dosya = KOK + '/cdn-' + url.replace(/[^\w.-]+/g, '_');
  if (!fs.existsSync(dosya)) execFileSync('curl', ['-fsSL', '-o', dosya, url]);
  return { status: 200, contentType: /\.css/.test(url) ? 'text/css' : 'application/javascript', body: fs.readFileSync(dosya) };
}

async function oturum(browser, kim, en, boy) {
  const c = await browser.newContext({ viewport: { width: en, height: boy }, deviceScaleFactor: 2, acceptDownloads: true, hasTouch: false });
  await c.route((u) => !u.href.startsWith(SITE) && /^https?:/.test(u.href), (r) => r.fulfill(disKaynak(r.request().url())));
  const p = await c.newPage();
  p.setDefaultTimeout(8000);
  p.istekler = [];
  p.on('request', (r) => p.istekler.push(r.url()));
  p.on('pageerror', (e) => konsol.push(`${p.url()} ${e.message}`));
  p.on('console', (m) => {
    if (m.type() !== 'error') return;
    // TinyMCE (WP çekirdeği) Chrome'un "unload" politikasına takılır; eklentisiz de çıkar, yönetici bölümünde doğrulanır.
    if (/unload is not allowed/.test(m.text())) cekirdekNotu.add(kim);
    else if (!/status of 403/.test(m.text())) konsol.push(`${p.url()} ${m.text()} ${m.location().url}`);
  });
  p.on('response', (r) => { if (r.status() === 403) agNotu.push(r.url() + ' ' + (r.request().postData() || '').slice(0, 80)); });
  p.on('dialog', (d) => { onayKutusu++; d.dismiss().catch(() => {}); });
  await p.goto(SITE + '/wp-login.php');
  await p.fill('#user_login', kim);
  await p.fill('#user_pass', kim + '-parola');
  await Promise.all([p.waitForNavigation(), p.click('#wp-submit')]);
  return p;
}
const git = async (p, yol) => { await p.goto(ADM + yol, { waitUntil: 'load' }); await p.waitForTimeout(250); };
const acikMi = (p) => p.evaluate(() => { const k = document.querySelector('.qrms-dk-bildirim'); return !!k && !k.hidden; });
const kapat = (p) => p.evaluate(() => { const k = document.querySelector('.qrms-dk-bildirim'); if (k) k.hidden = true; });
async function bildirimBekle(p) {
  try {
    await p.waitForFunction((m) => { const k = document.querySelector('.qrms-dk-bildirim'); return k && !k.hidden && k.querySelector('.qrms-dk-metin').textContent === m; }, MESAJ, { timeout: 6000 });
    return true;
  } catch (e) { return false; }
}

/** Ekrandaki yazma düğme/bağlantılarını işaretler; türlerine göre döndürür. */
function yazmaDenetimleri() {
  const izinli = ['admin.php', 'edit.php', 'post.php', 'edit-tags.php', 'term.php'];
  const gorunur = (e) => e.getClientRects().length > 0 && getComputedStyle(e).visibility !== 'hidden' && !e.disabled;
  const s = [];
  document.querySelectorAll('button, input[type=submit]').forEach((e) => {
    if (e.type === 'submit' && e.form && (e.form.getAttribute('method') || '').toLowerCase() === 'post' && gorunur(e) && !e.closest('#wpadminbar, .hidden')) s.push(e);
  });
  document.querySelectorAll('#wpbody-content a[href], .qrms-shell__content a[href]').forEach((a) => {
    const u = new URL(a.href, location.href);
    if (u.origin !== location.origin || !u.pathname.includes('/wp-admin/') || !gorunur(a) || (a.getAttribute('href') || '').startsWith('#')) return;
    const d = u.pathname.split('/').pop();
    const eylem = [...u.searchParams].some(([k, v]) => (k === 'action' && !['', '-1', 'edit'].includes(v)) || k === 'cf_action');
    if (!izinli.includes(d) || eylem) s.push(a);
  });
  return [...new Set(s)].map((e, i) => {
    e.setAttribute('data-dk-test', i);
    const ad = (e.textContent || e.value || '').trim().replace(/\s+/g, ' ').slice(0, 30);
    return { i, ad, tur: e.tagName === 'A' ? 'bağlantı:' + new URL(e.href).pathname.split('/').pop() : (/sil|çöp|iptal|temizle/i.test(ad) ? 'sil' : 'kaydet') };
  });
}

/** Her türden en çok iki denetim: sayfa değişmez, bildirim çıkar, onay kutusu açılmaz. */
async function yazmaDene(p, yol) {
  const liste = await p.evaluate(yazmaDenetimleri);
  const sayac = {};
  const kotu = [];
  let n = 0;
  for (const d of liste) {
    if ((sayac[d.tur] = (sayac[d.tur] || 0) + 1) > 2) continue;
    const once = p.url(), kutu = onayKutusu;
    await kapat(p);
    const el = p.locator(`[data-dk-test="${d.i}"]`);
    try { await el.click({ timeout: 1500 }); } catch (e) { await el.dispatchEvent('click'); }
    n++;
    const geldi = await bildirimBekle(p);
    if (!geldi || p.url() !== once || onayKutusu !== kutu) {
      kotu.push(`"${d.ad}" (${d.tur}) bildirim=${geldi} adres=${p.url() !== once} onay=${onayKutusu - kutu}`);
      if (p.url() !== once) await git(p, yol);
    }
  }
  return { n, toplam: liste.length, kotu };
}

async function seritDenetimi(p) {
  return p.evaluate(async () => {
    const serit = document.querySelector('.qrms-dk-serit').getBoundingClientRect();
    const sorun = [];
    const bak = (ad) => {
      const h = document.querySelector('.qrms-shell__header');
      if (h && h.getBoundingClientRect().top < serit.bottom - 0.5) sorun.push(ad + ': kabuk başlığı ' + Math.round(h.getBoundingClientRect().top) + ' < ' + serit.bottom);
      const bar = !h && document.querySelector('#wpadminbar');
      if (bar && bar.getBoundingClientRect().bottom > serit.top + 0.5 && serit.top < 1) sorun.push(ad + ': admin çubuğu örtülüyor');
    };
    window.scrollTo(0, 0); bak('üstte');
    const ic = document.querySelector('.qrms-shell__content, #wpbody-content');
    if (ic && ic.getBoundingClientRect().top < serit.bottom - 0.5) sorun.push('içerik şeridin altında');
    window.scrollTo(0, 600); await new Promise((r) => setTimeout(r, 60)); bak('kaydırınca');
    window.scrollTo(0, 0);
    const s = document.querySelector('.qrms-dk-serit');
    if (s.scrollHeight > s.clientHeight + 1) sorun.push('şerit metni kesiliyor');
    return sorun.join('; ');
  });
}

(async () => {
  fs.mkdirSync(GORUNTU, { recursive: true });
  const browser = await chromium.launch();
  const once = dbOzet();

  const ANA = ['qrms-overview', 'qrms-module-restoran-menu', 'qrms-module-qr-masa', 'qrms-module-qr-servis-paneli', 'qrms-module-qr-analiz',
    'qrms-module-qr-menu-muhendisligi', 'qrms-module-yorum-feedback', 'qrms-module-qr-ceviri', 'qrms-module-qr-chatbot', 'qrms-module-qr-galeri',
    'qrms-module-qr-acilis-ekrani', 'qrms-module-qr-calisma-saatleri', 'qrms-module-qr-paket-siparis', 'qrms-module-header-footer-builder',
    'qrms-module-qr-masa-oturum-guvenligi', 'qrms-settings'].map(sayfa);
  const EK = [`post.php?post=${T.urun[0]}&action=edit`, 'edit.php?post_type=rma_menu_item', sayfa('qrms-yf-yorumlar'), sayfa('qrmgm-sections'),
    sayfa('qrmgm-images&section=' + T.bolum), sayfa('qrmgm-settings'), sayfa('qrms-rm-kampanya'), sayfa('qrms-rm-kampanya&kampanya=' + T.kampanya),
    sayfa('qrms-yf-formlar'), sayfa('qrms-yf-formlar&tab=submissions'), sayfa('qrms-yf-odul&tab=codes'), sayfa('qrms-settings&tab=marka'),
    sayfa('qrms-rm-diger'), sayfa('qrms-sp-ayarlar'), sayfa('qrms-mm-rapor'), sayfa('qrms-an-urunler'), 'edit-tags.php?taxonomy=rma_category&post_type=rma_menu_item'];

  for (const [en, boy] of [[390, 844], [1440, 900]]) {
    bolum(`${en}px: ekranlar, şerit, Kaydet/Sil`);
    const p = await oturum(browser, 'demo', en, boy);
    let toplam = 0;
    for (const yol of [...ANA, ...EK]) {
      konsol.length = 0;
      await git(p, yol);
      const serit = await seritDenetimi(p);
      const r = await yazmaDene(p, yol);
      toplam += r.n;
      denetle(!serit && !r.kotu.length && !konsol.length, `${yol.replace('admin.php?page=', '')} (${r.n}/${r.toplam} düğme)`, [serit, ...r.kotu, ...konsol].filter(Boolean).join(' | '));
    }
    denetle(toplam > 30, `toplam ${toplam} yazma düğmesi/bağlantısı denendi`);

    await git(p, sayfa('qrms-overview'));
    await p.screenshot({ path: `${GORUNTU}/${en}-genel-bakis.png` });
    denetle('Demo' === (await p.locator('.qrms-shell__account-role').first().textContent()).trim(), 'rol etiketi "Demo"');
    const gizli = await p.evaluate(() => ['.qrms-shell__wp-admin-link', 'a[href*="qrms-acil-durum"]', 'a[href*="qrms-wizard"]', '#wp-admin-bar-new-content', '#wp-admin-bar-updates', '#wp-admin-bar-edit-profile', '#wp-admin-bar-user-info', '#wp-admin-bar-qrms-acil', 'a[href*="profile.php"]']
      .filter((s) => [...document.querySelectorAll(s)].some((e) => e.getClientRects().length && !(s.includes('profile.php') && e.closest('#adminmenu')))));
    denetle(!gizli.length, 'gizlenen bağlantılar görünmüyor', gizli.join(', '));
    if (en < 1024) {
      await p.locator('.qrms-shell__header button[aria-controls]').first().click();
      await p.waitForTimeout(400);
      const d = await p.evaluate(() => [document.querySelector('.qrms-shell__sidebar').getBoundingClientRect().top, document.querySelector('.qrms-dk-serit').getBoundingClientRect().bottom]);
      denetle(d[0] >= d[1] - 0.5, 'açık yan menü şeridin altından başlıyor', d.join(' / '));
      await p.screenshot({ path: `${GORUNTU}/${en}-yan-menu.png` });
    }

    await git(p, sayfa('qrms-module-qr-masa'));
    await p.locator('button[name=qmo_masa_ekle]').click();
    await bildirimBekle(p);
    await p.screenshot({ path: `${GORUNTU}/${en}-masalar-bildirim.png` });
    await git(p, `post.php?post=${T.urun[0]}&action=edit`);
    await p.fill('#title', 'Değiştirilmiş ad');
    await p.locator('#publish').click();
    denetle(await bildirimBekle(p), 'ürün düzenleme: "Güncelle" bildirim veriyor');
    await p.screenshot({ path: `${GORUNTU}/${en}-urun-duzenleme.png` });
    await p.locator('.qrms-dk-kapat').focus();
    await p.keyboard.press('Enter');
    denetle(!(await acikMi(p)), 'bildirim klavyeyle (Enter) kapanıyor');
    await p.locator('#publish').click();
    await bildirimBekle(p);
    await p.keyboard.press('Escape');
    denetle(!(await acikMi(p)), 'bildirim Esc ile kapanıyor');
    denetle(await p.locator('.qrms-dk-bolge[role=status]').count() === 1, 'bildirim bölgesi role="status"');
    await p.context().close();
  }

  bolum('AJAX ile kaydeden ekranlar (1440px): bildirim + eski hâl');
  const p = await oturum(browser, 'demo', 1440, 900);
  const ajax = async (ad, yol, eylemAdi, durum, islem, hazirla) => {
    konsol.length = 0;
    await git(p, yol);
    if (hazirla) { try { await hazirla(); } catch (e) { return denetle(false, ad, 'hazırlık yapılamadı: ' + e.message.split('\n')[0]); } }
    await kapat(p);
    const ilk = await p.evaluate(durum);
    const kutu = onayKutusu;
    const yanit = p.waitForResponse((r) => r.url().includes('admin-ajax.php') && (r.request().postData() || '').includes(eylemAdi), { timeout: 8000 }).catch(() => null);
    try { await islem(); } catch (e) { return denetle(false, ad, 'işlem yapılamadı: ' + e.message.split('\n')[0]); }
    const r = await yanit;
    const geldi = await bildirimBekle(p);
    await p.waitForTimeout(500);
    const son = await p.evaluate(durum);
    const kaydedildi = await p.evaluate(() => [...document.querySelectorAll('.qrm-wf-save-status, .rma-bildirim, .qmo-cb-oneri-bildirim, #qhz-durum, [role=status]:not(.qrms-dk-bolge)')]
      .filter((e) => e.getClientRects().length).map((e) => e.textContent.trim()).filter((t) => /kaydedildi|güncellendi|silindi/i.test(t) && !/kaydedile|kaydedilmez/i.test(t)));
    return denetle(r && r.status() === 403 && geldi && JSON.stringify(ilk) === JSON.stringify(son) && onayKutusu === kutu && !kaydedildi.length && !konsol.length, ad,
      `yanıt=${r && r.status()} bildirim=${geldi} önce=${JSON.stringify(ilk)} sonra=${JSON.stringify(son)} onay=${onayKutusu - kutu} ${kaydedildi} ${konsol.join(' ')}`);
  };
  const isaretli = (s) => `[...document.querySelectorAll('${s}')].map(e => e.checked)`;
  const sirala = (s) => `[...document.querySelectorAll('${s}')].map(e => e.getAttribute('data-id') || e.id || e.textContent.trim().slice(0, 30))`;
  const surukle = async (tutamac, hedef) => {
    const a = await p.locator(tutamac).first().boundingBox(), b = await p.locator(hedef).nth(1).boundingBox();
    await p.mouse.move(a.x + a.width / 2, a.y + a.height / 2);
    await p.mouse.down();
    await p.mouse.move(a.x + a.width / 2, b.y + b.height - 3, { steps: 25 });
    await p.mouse.up();
  };

  await ajax('hızlı ayarlar anahtarı', sayfa('qrms-overview'), 'qrms_',
    "[...document.querySelectorAll('[data-qhz-sw]')].map(e => e.className + e.getAttribute('aria-checked') + e.getAttribute('aria-pressed'))",
    async () => { const b = p.locator('[data-qhz-sw]:not([disabled])').first(); await b.evaluate((e) => { e.closest('details').open = true; }); await b.click(); });
  await ajax('galeri: bölüm anahtarı', sayfa('qrmgm-sections'), 'qrmgm_', isaretli('.qrmgm-toggle-section'),
    () => p.locator('.qrmgm-toggle-section').first().click({ force: true }));
  await ajax('galeri: bölüm sil (confirm kutusu yok)', sayfa('qrmgm-sections'), 'qrmgm_delete_section', sirala('#qrmgm-sections-sortable > *'),
    () => p.locator('.qrmgm-delete-section').first().click());
  await ajax('galeri: bölüm sürükle-bırak', sayfa('qrmgm-sections'), 'qrmgm_reorder_sections', sirala('#qrmgm-sections-sortable > *'),
    () => surukle('#qrmgm-sections-sortable .qrmgm-drag-handle', '#qrmgm-sections-sortable > *'));
  await ajax('galeri: görsel anahtarı', sayfa('qrmgm-images&section=' + T.bolum), 'qrmgm_toggle_image_status', isaretli('.qrmgm-toggle-image'),
    () => p.locator('.qrmgm-toggle-image').first().click({ force: true }));
  await ajax('menü performansı: satır maliyeti', sayfa('qrms-mm-maliyet'), 'qrms_mm_maliyet',
    "[...document.querySelectorAll('.qrms-mm-maliyet-alan')].map(e => e.value)",
    async () => { await p.locator('.qrms-mm-maliyet-alan').first().fill('99'); await p.keyboard.press('Tab'); });
  await ajax('chatbot: asistan aç/kapa', sayfa('qrms-module-qr-chatbot'), 'qmo_chatbot_toggle',
    "document.querySelector('#qmo-cb-hub-switch').getAttribute('aria-pressed')", () => p.locator('#qmo-cb-hub-switch').click());
  await ajax('chatbot: öneri kuralı anahtarı', sayfa('qrms-chatbot-oneri'), 'qmo_chatbot_oneri_kural_toggle', isaretli('.qmo-cb-oneri-kural-aktif'),
    () => p.locator('.qmo-cb-oneri-kural-aktif').first().click({ force: true }));
  await ajax('yorum iş akışı: durum seçimi', sayfa('qrms-yf-yorumlar'), 'qrm_review_workflow_save',
    "[...document.querySelectorAll('.qrm-wf-status')].map(e => e.value)",
    // selectOption güvenilmeyen (isTrusted=false) olay üretir; ok tuşu gerçek kullanıcı gibidir.
    async () => { await p.locator('.qrm-wf-status').first().focus(); await p.keyboard.press('ArrowDown'); });
  const satir = (s) => `[...document.querySelectorAll('.wp-list-table tbody input[type=checkbox]:not([id^=cb-])')].map(e => e.checked)`;
  await ajax('ürün listesi: yayın anahtarı', 'edit.php?post_type=rma_menu_item', 'rma_toggle_status', satir(),
    () => p.locator('.wp-list-table tbody input[type=checkbox]:not([id^=cb-])').first().click({ force: true }));
  await ajax('ürün listesi: stok anahtarı', 'edit.php?post_type=rma_menu_item', 'rma_toggle_tukendi', satir(),
    () => p.locator('.wp-list-table tbody input[type=checkbox]:not([id^=cb-])').nth(1).click({ force: true }));
  await ajax('ürün listesi: hızlı düzenle → Güncelle', 'edit.php?post_type=rma_menu_item', 'inline-save',
    "[...document.querySelectorAll('.wp-list-table tbody .row-title')].map(e => e.textContent)",
    async () => {
      await p.locator('.rma-menu__btn').first().click();
      await p.locator('.rma-menu__list:not([hidden]) .editinline').click();
      await p.locator('tr.inline-editor input[name=post_title]').fill('Değişti');
      await p.locator('tr.inline-editor .save').click();
    });
  await ajax('kategori sıralaması: sürükle-bırak', sayfa('rma_category_order'), 'rma_save_category_order', sirala('.ui-sortable > *'),
    () => surukle('.ui-sortable > *', '.ui-sortable > *'));
  await ajax('kampanya banner: sıra oku', sayfa('qrms-rm-kampanya-banner&banner_adim=kampanyalar'), 'qmo_banner_sira_kaydet',
    "[...document.querySelectorAll('[data-banner-sira] [data-sira-etiket]')].map(e => e.textContent + e.closest('[data-banner-sira] > *').textContent.trim().slice(0, 40))",
    () => p.locator('.rma-banner-sira-btn:not([disabled])').first().click());

  bolum('Faz 2\'de denenmemiş AJAX işlemleri (1440px): bildirim + eski hâl');
  const degerler = (s) => `[...document.querySelectorAll('${s}')].map(e => e.value)`;

  await git(p, sayfa('qrms-chatbot-canli'));
  const canliAc = async () => { await p.locator('#qmo-canli-govde .qmo-canli-satir button, #qmo-canli-govde .qmo-canli-satir').first().click(); await p.locator('#qmo-canli-modal').waitFor(); await p.waitForTimeout(700); };
  const canliDurum = "[document.querySelectorAll('#qmo-canli-yazisma > *').length, document.querySelector('#qmo-canli-gonder').disabled, document.querySelectorAll('.qmo-canli-satir').length, !document.querySelector('#qmo-canli-modal').hidden]";
  await ajax('canlı sohbet: mesaj gönder', sayfa('qrms-chatbot-canli'), 'qmo_chatbot_canli_mesaj_gonder', canliDurum,
    async () => { await p.locator('#qmo-canli-mesaj').fill('Geliyoruz'); await p.locator('#qmo-canli-gonder').click(); }, canliAc);
  await ajax('canlı sohbet: görüşmeyi kapat', sayfa('qrms-chatbot-canli'), 'qmo_chatbot_canli_kapat', canliDurum,
    () => p.locator('#qmo-canli-kapat-buton').click(), canliAc);

  const kurallar = "[...document.querySelectorAll('#qmo-cb-oneri-kural-listesi tr')].map(e => e.textContent.replace(/\\s+/g, ' ').trim())";
  await ajax('öneri kuralı: ekle', sayfa('qrms-chatbot-oneri'), 'qmo_chatbot_oneri_kural_ekle', kurallar, async () => {
    await p.locator('#qmo-cb-oneri-kaynak').selectOption(String(T.urun[1]));
    await p.locator('#qmo-cb-oneri-hedef').selectOption(String(T.urun[0]));
    await p.locator('#qmo-cb-oneri-kural-form [type=submit]').click();
  });
  await ajax('öneri kuralı: sil', sayfa('qrms-chatbot-oneri'), 'qmo_chatbot_oneri_kural_sil', kurallar,
    () => p.locator('.qmo-cb-oneri-kural-sil').first().click());

  await ajax('yorum: görevli atama', sayfa('qrms-yf-yorumlar'), 'qrm_review_workflow_save', degerler('.qrm-wf-assignee'),
    async () => { await p.locator('.qrm-wf-assignee').first().focus(); await p.keyboard.press('ArrowDown'); });
  await ajax('yorum: iç not', sayfa('qrms-yf-yorumlar'), 'qrm_review_workflow_save', degerler('.qrm-wf-note'),
    async () => { await p.keyboard.type('gizli not'); },
    async () => { await p.locator('.qrm-wf-note-toggle').first().click(); });

  const maliyet = "[...document.querySelectorAll('.qrms-mm-maliyet-alan')].map(e => e.value + ':' + e.readOnly)";
  await ajax('reçete kaydet', sayfa('qrms-mm-maliyet'), 'qrms_mm_recete', maliyet,
    () => p.locator('.qrms-mm-recete-kaydet:visible').first().click(),
    async () => {
      await p.locator('.qrms-mm-recete-ac').first().click();
      await p.locator('.qrms-mm-recete-ekle:visible').first().click();
      await p.locator('.qrms-mm-recete-malzeme:visible').last().selectOption({ index: 1 });
      await p.locator('.qrms-mm-recete-miktar:visible').last().fill('100');
    });

  // Kasa: "Sorgula" okuma listesinde değil; "Kullanıldı" düğmesi demo için hiç oluşmaz.
  await ajax('kasa: kod sorgula (Kullanıldı yolunun ilk adımı)', sayfa('qrms-yf-odul&view=kasa'), 'qrm_reward_admin_lookup',
    "document.querySelectorAll('#qrm-rw-kasa-mark, .qrm-rw-mark-used-btn').length",
    async () => { await p.locator('#qrm-rw-kasa-input').fill(T.kod); await p.locator('#qrm-rw-kasa-lookup').click(); });

  await ajax('analitik: kayıtları temizle', sayfa('qrms-an-sistem'), 'qrms_analitik_temizle',
    "[document.querySelector('#qrms-an-confirm').hidden, document.querySelector('#qrms-an-confirm-ok').disabled, document.querySelector('#qrms-an-confirm-ok').textContent.trim()]",
    async () => { await p.locator('#qrms-an-clear').click(); await p.locator('#qrms-an-confirm-ok').click(); });

  const kartlar = "[...document.querySelectorAll('#qrmgm-images-grid .qrmgm-image-card')].map(e => e.getAttribute('data-id') + e.querySelector('.qrmgm-card-body').textContent.replace(/\\s+/g, ' '))";
  const galeri = sayfa('qrmgm-images&section=' + T.bolum);
  await ajax('galeri: görsel düzenle → Kaydet', galeri, 'qrmgm_save_image', kartlar,
    async () => { await p.locator('#qrmgm-image-modal input[type=text]').first().fill('Değişti'); await p.locator('#qrmgm-i-save').click(); },
    async () => { await p.locator('.qrmgm-edit-image').first().click(); await p.locator('#qrmgm-image-modal').waitFor(); });
  await ajax('galeri: görsel sürükle-bırak', galeri, 'qrmgm_reorder_images', kartlar, async () => {
    const a = await p.locator('.qrmgm-card-drag').nth(0).boundingBox(), b = await p.locator('.qrmgm-image-card').nth(1).boundingBox();
    await p.mouse.move(a.x + a.width / 2, a.y + a.height / 2);
    await p.mouse.down();
    // CSS grid'de jQuery sortable yalnız dikey yönü izler: komşunun sütununda aşağı inip geri çıkılır.
    const x = a.x + a.width / 2 + (b.x - a.x + 5);
    for (const y of [a.y + 8, a.y + 200, a.y + 60]) await p.mouse.move(x, y, { steps: 20 });
    await p.mouse.up();
  });

  const banner = "[...document.querySelectorAll('[data-satir-aktif]')].map(e => e.checked + e.closest('li').querySelector('[data-satir-aktif-etiket]').textContent.trim()).concat([...document.querySelectorAll('[data-satir-odak]')].map(e => e.value))";
  await ajax('banner satırı: yayında anahtarı', sayfa('qrms-rm-kampanya-banner&banner_adim=kampanyalar'), 'qmo_banner_satir_kaydet', banner,
    () => p.locator('[data-satir-aktif]').first().click({ force: true }));

  bolum('Düğmesine basılmadan yazan yollar (1440px)');
  const durdu = async (ad, yol, islem) => {
    konsol.length = 0;
    await git(p, yol);
    const adres = p.url(), kutu = onayKutusu;
    let not = '';
    try { await islem(); } catch (e) { not = e.message.split('\n')[0]; }
    const geldi = await bildirimBekle(p);
    denetle(!not && geldi && p.url() === adres && onayKutusu === kutu && !konsol.length, ad, `${not} bildirim=${geldi} adres=${p.url() !== adres} onay=${onayKutusu - kutu} ${konsol.join(' ')}`);
  };
  const sec = () => p.locator('.wp-list-table tbody .check-column input[type=checkbox]').first().click({ force: true });
  await durdu('ürün listesi: toplu düzenle → Güncelle', 'edit.php?post_type=rma_menu_item', async () => { await sec(); await p.locator('.rma-toplu__btn', { hasText: 'Toplu düzenle' }).click(); await p.locator('#bulk_edit').waitFor(); if (await acikMi(p)) throw new Error('panel açılırken bildirim çıktı'); await p.locator('#bulk_edit').click(); });
  await durdu('ürün düzenleme: başlıkta Enter', `post.php?post=${T.urun[0]}&action=edit`, () => p.press('#title', 'Enter'));

  await git(p, 'edit.php?post_type=rma_menu_item');
  denetle(!(await p.locator('a[href*="action=trash"], option[value=trash], .rma-toplu__btn--tehlike').count()), 'ürün listesinde demo için "Çöpe at" hiç basılmıyor (silme yetkisi yok)');

  bolum('Çalışmaya devam edenler (1440px)');
  const calisiyor = async (ad, is) => {
    konsol.length = 0;
    await kapat(p);
    let sonuc = false, not = '';
    try { sonuc = await is(); } catch (e) { not = e.message.split('\n')[0]; }
    const sesli = await acikMi(p);
    denetle(sonuc && !sesli && !konsol.length, ad, `${not} bildirim=${sesli} ${konsol.join(' ')}`);
  };
  await calisiyor('sekme', async () => {
    await git(p, sayfa('qrmgm-settings'));
    const s = p.locator('.qrmgm-settings-tabs .nav-tab').nth(1);
    await s.click();
    return /nav-tab-active/.test(await s.getAttribute('class'));
  });
  await calisiyor('akordeon', async () => {
    await git(p, sayfa('qrms-overview'));
    const b = p.locator('.qrms-shell__sidebar button[aria-expanded][aria-controls]').first();
    const o = await b.getAttribute('aria-expanded');
    await b.click();
    return o !== await b.getAttribute('aria-expanded');
  });
  await calisiyor('renk seçici', async () => {
    await git(p, sayfa('qrms-module-qr-calisma-saatleri'));
    await p.locator('.wp-color-result').first().click();
    return p.locator('.iris-picker').first().isVisible();
  });
  await calisiyor('canlı önizleme (form oluşturucu, 200)', async () => {
    const y = p.waitForResponse((r) => (r.request().postData() || '').includes('qrm_cf_builder_preview'));
    await git(p, sayfa('qrms-yf-formlar&view=edit&form_id=' + T.form));
    await p.locator('#qrm-fb-preview-toggle').click();
    return (await y).status() === 200;
  });
  await calisiyor('arama (ürün listesi)', async () => {
    await git(p, 'edit.php?post_type=rma_menu_item');
    await p.fill('#post-search-input', 'Adana');
    await Promise.all([p.waitForNavigation(), p.press('#post-search-input', 'Enter')]);
    return /[?&]s=Adana/.test(p.url()) && await p.locator('.wp-list-table tbody tr.type-rma_menu_item').count() === 1;
  });
  await calisiyor('filtre (kategori → Uygula)', async () => {
    await git(p, 'edit.php?post_type=rma_menu_item');
    const s = p.locator('.tablenav.top select:not([name^=action])').first();
    await s.selectOption({ index: 1 });
    await Promise.all([p.waitForNavigation(), p.locator('#post-query-submit').click()]);
    return !/demo=1/.test(p.url()) && /edit\.php\?.*filter_action/.test(p.url());
  });
  await calisiyor('sıralama (sütun başlığı)', async () => {
    await git(p, 'edit.php?post_type=rma_menu_item');
    await Promise.all([p.waitForNavigation(), p.locator('.wp-list-table thead th.sortable a, .wp-list-table thead th.sorted a').first().click()]);
    return /orderby=/.test(p.url()) && !/demo=1/.test(p.url());
  });
  sql("INSERT INTO wp_usermeta (user_id, meta_key, meta_value) VALUES (2, 'edit_rma_menu_item_per_page', '1')");
  await calisiyor('sayfalama', async () => {
    await git(p, 'edit.php?post_type=rma_menu_item');
    await Promise.all([p.waitForNavigation(), p.locator('.tablenav.top a.next-page').click()]);
    return /paged=2/.test(p.url()) && !/demo=1/.test(p.url());
  });
  sql("DELETE FROM wp_usermeta WHERE user_id=2 AND meta_key='edit_rma_menu_item_per_page'");
  for (const tur of ['png', 'pdf']) {
    await calisiyor('QR ' + tur.toUpperCase() + ' indirme', async () => {
      await git(p, sayfa('qrms-module-qr-masa'));
      const [d] = await Promise.all([p.waitForEvent('download'), p.locator('.qmo-dl-' + tur).first().click()]);
      return fs.statSync(await d.path()).size > 500 && d.suggestedFilename().endsWith('.' + tur);
    });
  }

  bolum('Gizlenen ve kapalı adresler (doğrudan)');
  const kapali = [sayfa('qrms-acil-durum'), sayfa('qrms-wizard'), sayfa('qrms-settings&tab=eposta'), sayfa('qrms-settings&tab=tasima'),
    sayfa('qrms-settings&tab=E.posta'), 'profile.php', 'update-core.php', 'post-new.php', 'post-new.php?post_type=rma_menu_item', 'user-new.php', 'index.php'];
  for (const yol of kapali) {
    await p.goto(ADM + yol);
    denetle(/page=qrms-overview&demo=1/.test(p.url()) && await acikMi(p), yol, p.url());
  }
  await git(p, sayfa('qrms-overview'));
  const arama = await p.evaluate(() => JSON.stringify(window.qrmsOzellikArama || window.qrmsOzellik || document.documentElement.innerHTML));
  denetle(!/(tab=(eposta|tasima)|page=(qrms-acil-durum|qrms-wizard))(?![^<]*\])/.test(arama.replace(/a\[href\*=[^\]]*\]/g, '')), 'sayfa kaynağında ve özellik aramasında kapalı ekran adresi yok',
    (arama.match(/.{40}(tab=(eposta|tasima)|page=(qrms-acil-durum|qrms-wizard)).{20}/) || [''])[0]);
  await p.goto(SITE + '/');
  denetle(!(await p.locator('#wp-admin-bar-new-content, #wp-admin-bar-edit-profile, #wp-admin-bar-updates, #wp-admin-bar-qrms-acil').count()), 'ön yüz admin çubuğunda yeni/güncelleme/profil yok');

  bolum('Ürün düzenleme ekranı 90 sn açık');
  konsol.length = 0;
  agNotu.length = 0;
  await git(p, `post.php?post=${T.urun[0]}&action=edit`);
  await p.fill('#title', 'Kurcalanmış ad');
  await p.locator('#poststuff input[type=checkbox]:visible').first().click({ force: true });
  await p.waitForTimeout(90000);
  denetle(!(await acikMi(p)), '90 sn sonunda bildirim yok');
  // wp-compression-test: WP çekirdeği, sıkıştırma ayarı hiç yazılmamış (taze) sitede gönderir; sessiz kalır.
  const diger = agNotu.filter((u) => !/action=wp-compression-test/.test(u));
  console.log(`  bilgi  90 sn içinde wp-compression-test 403: ${agNotu.length - diger.length}`);
  denetle(!diger.length && !konsol.length, '90 sn içinde başka 403 ve konsol hatası yok', `${diger.join(' ')} ${konsol.join(' ')}`);
  const kutu = onayKutusu;
  await git(p, sayfa('qrms-overview'));
  denetle(onayKutusu === kutu && /qrms-overview/.test(p.url()), 'alan değiştikten sonra ayrılırken uyarı çıkmıyor');

  bolum('Veritabanı');
  denetle(dbOzet() === once, 'demo ile yapılan tüm tıklamalardan sonra DB birebir aynı (transient, cron, oturum hariç)');

  bolum('Yönetici: demo varlığı yok');
  const y = await oturum(browser, 'yonetici', 1440, 900);
  const iz = [];
  for (const yol of [sayfa('qrms-overview'), 'edit.php?post_type=rma_menu_item', `post.php?post=${T.urun[0]}&action=edit`, sayfa('qrms-module-qr-masa')]) {
    await git(y, yol);
    if (await y.evaluate(() => /qrms-dk|qrmsDk|qrms-demo-kilidi\/assets/.test(document.documentElement.innerHTML))) iz.push(yol);
  }
  await y.goto(SITE + '/');
  denetle(!iz.length && !y.istekler.some((u) => u.includes('qrms-demo-kilidi')), 'sayfa kaynağında ve isteklerde demo varlığı yok', iz.join(' '));
  await git(y, `post.php?post=${T.urun[0]}&action=edit`);
  denetle(await y.evaluate(() => !!(window.wp && wp.heartbeat && wp.autosave)), 'yöneticide heartbeat ve autosave yüklü');
  denetle(!cekirdekNotu.has('demo') || cekirdekNotu.has('yonetici'), 'TinyMCE "unload" konsol satırı yöneticide de çıkıyor (WP çekirdeği, sayımdan hariç)');
  await git(y, sayfa('qrms-overview'));
  denetle('Yönetici' === (await y.locator('.qrms-shell__account-role').first().textContent()).trim() && await y.locator('.qrms-shell__wp-admin-link').isVisible(), 'yöneticide rol etiketi ve WordPress Yönetimi bağlantısı yerinde');

  await browser.close();
  console.log(`\nARAYÜZ SONUCU: ${hata ? 'BAŞARISIZ' : 'BAŞARILI'} (${hata} hata)`);
  process.exit(hata ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
