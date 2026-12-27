/**
 * Faz 3 tarayıcı testi: ziyaretçi ve demo hesabı, 390px. Önce kur.sh + onyuz.php çalışmış olmalı.
 */
const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const fs = require('fs');

const KOK = process.env.KOK || '/tmp/qrms-dk-test';
const SITE = 'http://127.0.0.1:' + (process.env.PORT || '8099');
const GORUNTU = process.env.GORUNTU || KOK + '/goruntu';
const MESAJ = 'Demo: gönderilmedi';

let hata = 0;
const bolum = (ad) => console.log('\n== ' + ad);
const denetle = (kosul, ad, ayrinti = '') => {
  if (!kosul) hata++;
  console.log((kosul ? '  GEÇTİ ' : '  KALDI ') + ad + (!kosul && ayrinti ? ' — ' + ayrinti : ''));
  return kosul;
};
const sql = (q) => execFileSync('mariadb', ['-uroot', '-S', KOK + '/db.sock', '-N', 'wp', '-e', q]).toString().trim();
const sayim = () => sql("SELECT (SELECT COUNT(*) FROM wp_qrm_reviews),(SELECT COUNT(*) FROM wp_qrm_custom_form_submissions),(SELECT COUNT(*) FROM wp_qrm_reward_codes),(SELECT COUNT(*) FROM wp_rma_analytics WHERE event_type IN ('review_submit','form_submit','waiter_call','bill_call','order'))");

async function sayfaAc(browser, kim, adres) {
  const c = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true });
  await c.route((u) => !u.href.startsWith(SITE) && /^https?:/.test(u.href), (r) => r.fulfill({ status: 200, body: '' }));
  const p = await c.newPage();
  p.setDefaultTimeout(8000);
  p.hatalar = [];
  p.on('pageerror', (e) => p.hatalar.push(e.message));
  p.on('dialog', (d) => d.accept().catch(() => {}));
  if (kim) {
    await p.goto(SITE + '/wp-login.php');
    await p.fill('#user_login', kim);
    await p.fill('#user_pass', kim + '-parola');
    await Promise.all([p.waitForNavigation(), p.click('#wp-submit')]);
  }
  await p.goto(SITE + adres, { waitUntil: 'load' });
  await p.waitForTimeout(1500);
  return p;
}
const toastAcik = (p) => p.waitForFunction((m) => {
  const k = document.querySelector('.qrms-dk-onyuz');
  return k && k.style.display !== 'none' && k.textContent.indexOf(m) > -1;
}, MESAJ, { timeout: 8000 }).then(() => true, () => false);
const toastKapat = (p) => p.evaluate(() => { const k = document.querySelector('.qrms-dk-onyuz'); if (k) k.style.display = 'none'; });
const metinde = (p, secici) => p.waitForFunction(([s, m]) => Array.from(document.querySelectorAll(s)).some((e) => e.offsetParent !== null && e.textContent.indexOf(m) > -1), [secici, MESAJ], { timeout: 8000 }).then(() => true, () => false);
const resim = (p, ad) => p.screenshot({ path: `${GORUNTU}/onyuz-${ad}.png` });

/** Adımlı formu doldurur: görünen yıldızları/alanları doldurup "Devam" ile sona gider. */
async function formGonder(p, formSecici) {
  for (let adim = 0; adim < 8; adim++) {
    await p.evaluate((s) => {
      const f = document.querySelector(s);
      f.querySelectorAll('input[type=radio][value="5"]').forEach((r) => { r.checked = true; r.dispatchEvent(new Event('change', { bubbles: true })); });
      f.querySelectorAll('textarea, input[type=text], input[type=email], input[type=tel]').forEach((i) => {
        if (i.name === 'qrm_website' || i.tabIndex === -1 || i.offsetParent === null) return;
        i.value = i.type === 'email' ? 'a@example.com' : i.type === 'tel' ? '05000000000' : 'Deneme metni';
        i.dispatchEvent(new Event('input', { bubbles: true }));
      });
      f.querySelectorAll('input[type=checkbox]').forEach((c) => { if (c.offsetParent !== null) c.checked = true; });
    }, formSecici);
    const gonder = p.locator(`${formSecici} button[type=submit]:visible`);
    if (await gonder.count()) {
      await p.waitForTimeout(3500); // zaman tuzağı
      await gonder.first().click();
      return true;
    }
    const ileri = p.locator(`${formSecici} .qrm-cf-step-next:visible, ${formSecici} #qrm-step-next:visible`);
    if (!(await ileri.count())) return false;
    await ileri.first().click();
    await p.waitForTimeout(600);
  }
  return false;
}

(async () => {
  fs.mkdirSync(GORUNTU, { recursive: true });
  fs.writeFileSync(KOK + '/demo-site', '');
  const browser = await chromium.launch();
  sql("DELETE FROM wp_options WHERE option_name LIKE '\\_transient\\_%'");
  const once = sayim();

  for (const kim of ['', 'demo']) {
    const k = kim || 'ziyaretçi';
    bolum(`${k} — masa oturumu (390px)`);
    let p = await sayfaAc(browser, kim, '/?pagename=on-yuz&masa=masa-1');

    const cagri = async (sinif, ad) => {
      const d = p.locator(`.qmo-cagri-btn--${sinif}`).first();
      await d.scrollIntoViewIfNeeded();
      await d.click();
      denetle(await toastAcik(p), `${ad}: bildirim "${MESAJ}"`);
      await p.waitForTimeout(400);
      const yazi = await d.innerText();
      denetle(/Demo/.test(yazi) || yazi.indexOf(MESAJ) > -1, `${ad}: düğme yazısı demo`, yazi);
      await resim(p, `${kim || 'ziyaretci'}-${sinif}`);
      await toastKapat(p);
    };
    await cagri('garson', 'Garson Çağır');

    denetle(await formGonder(p, '#qrm-review-form'), 'yorum formu gönderildi');
    denetle(await metinde(p, '#qrm-form-box, #qrm-form-box *'), `yorum formu mesajı "${MESAJ}"`);
    await resim(p, `${kim || 'ziyaretci'}-yorum`);
    await toastKapat(p);

    denetle(await formGonder(p, '.qrm-cf-form-el'), 'özel form gönderildi');
    denetle(await metinde(p, '.qrm-cf-form, .qrm-cf-form *, [id^=qrmcf] *'), `özel form mesajı "${MESAJ}"`);
    await resim(p, `${kim || 'ziyaretci'}-form`);
    await toastKapat(p);

    await p.locator('.rma-card', { hasText: 'Adana Kebap' }).first().click();
    await p.locator('.qmo-add').first().click();
    await p.waitForTimeout(500);
    await p.evaluate(() => { const x = document.querySelector('.rma-modal-close, [class*=modal-close]'); if (x) x.click(); });
    await p.waitForTimeout(400);
    await p.locator('#qmo-bar, .qmo-bar').first().click();
    await p.locator('#qmo-send').click();
    denetle(await toastAcik(p), `sepet siparişi: bildirim "${MESAJ}"`);
    await p.waitForTimeout(500);
    denetle(await metinde(p, '[class*=qmo-] '), 'sepet paneli kendi başarı metninde de demo diyor');
    await resim(p, `${kim || 'ziyaretci'}-siparis`);
    await toastKapat(p);
    await p.evaluate(() => document.getElementById('qmo-x').click());
    await p.waitForTimeout(500);

    // Sohbetten sipariş ve ödül kodu, Gemini yanıtı/ödül penceresi gerektirir; ön yüzün fetch'iyle denenir.
    await p.evaluate(() => {
      const fd = new FormData();
      fd.append('action', 'gemini_bot_siparis');
      return fetch(qmoSepet.ajaxUrl, { method: 'POST', body: fd });
    });
    denetle(await toastAcik(p), 'sohbet siparişi (fetch): bildirim');
    await toastKapat(p);

    // Başarılı hesap isteği ana eklentinin puanlama penceresini açar; bu yüzden en sonda.
    await cagri('hesap', 'Hesap İste');
    denetle(!p.hatalar.length, 'JS hatası yok', p.hatalar.join(' | '));
    await p.context().close();

    bolum(`${k} — paket sipariş, masa yok (390px)`);
    sql("DELETE FROM wp_options WHERE option_name LIKE '\\_transient\\_%'");
    p = await sayfaAc(browser, kim, '/?pagename=on-yuz');
    await p.locator('.rma-card', { hasText: 'Adana Kebap' }).first().click();
    await p.locator('.rma-modal-body [class*=qrms-ps] button, button[class*=qrms-ps-ekle]').last().click();
    await p.evaluate(() => { const x = document.querySelector('.rma-modal-close, [class*=modal-close]'); if (x) x.click(); });
    await p.waitForTimeout(400);
    await p.locator('.qrms-ps-cubuk').click();
    await p.locator('.qrms-ps-panel .qrms-ps-btn-ana, [role=dialog] .qrms-ps-btn-ana').first().click();
    const f = p.locator('form:has(#qrms-ps-kvkk)');
    for (const alan of await f.locator('input[type=text], input[type=tel], textarea').all()) {
      if ((await alan.getAttribute('name')) === 'web' || !(await alan.isVisible())) continue;
      await alan.fill((await alan.getAttribute('type')) === 'tel' ? '05000000000' : 'Deneme adres satırı 1');
    }
    await f.locator('input[type=radio]').first().check().catch(() => {});
    await p.locator('#qrms-ps-kvkk').check();
    const adresOnce = p.url();
    await f.locator('button[type=submit]').click();
    denetle(await metinde(p, '.qrms-ps-hata, form:has(#qrms-ps-kvkk) *'), `paket formu mesajı "${MESAJ}"`);
    denetle(p.url() === adresOnce, 'WhatsApp adresine gidilmedi', p.url());
    await resim(p, `${kim || 'ziyaretci'}-paket`);
    denetle(!p.hatalar.length, 'JS hatası yok', p.hatalar.join(' | '));
    await p.context().close();
  }

  bolum('Veritabanı');
  denetle(sayim() === once, 'yorum, gönderim, ödül kodu, çağrı/sipariş olayı sayısı değişmedi', `${once} → ${sayim()}`);

  await browser.close();
  fs.unlinkSync(KOK + '/demo-site');
  console.log('\nHATA SAYISI: ' + hata);
  process.exit(hata ? 1 : 0);
})().catch((e) => { console.log('ÇÖKTÜ: ' + e.stack); process.exit(1); });
