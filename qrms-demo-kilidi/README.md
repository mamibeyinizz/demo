# QRMS Demo Kilidi

QR Menu Suite'in herkese açık demo sitesi için. İki ayrı koruma yapar:

| Koruma | Ne zaman çalışır |
|---|---|
| "QRMS Demo" hesabı paneli gezer, hiçbir şeyi değiştiremez | Her zaman |
| Ziyaretçi yorum, form, sipariş ve çağrıları kaydedilmez ("Demo: gönderilmedi"); örnek veri komutları açılır | Yalnız `QRMS_DK_DEMO_SITE === true` iken |

Gereksinim: WordPress 6.0+, PHP 7.4+, QR Menu Suite.

## Kurulum sırası

1. **Ayrı alan adı ve ayrı lisans.** Demo'yu canlı bir müşteri sitesine kurmayın.
2. WordPress'i kurun. *Ayarlar → Genel → Site dili: Türkçe (tr_TR).*
3. **Klasik tema ya da Elementor şablonu kullanın.** Testlerde blok temada (site düzenleyicili) ana eklentinin kısa kodları bozuldu: sepet çalışmadı, adımlı formlar ilerlemedi. Bu, bu eklenti olmadan da oluyor.
4. QR Menu Suite'i kurun, lisansı girin, modülleri açın, panel ekranlarını bir kez yönetici olarak gezin.
5. Bu eklentinin zip'ini yükleyip etkinleştirin.
6. `wp-config.php` içinde "That's all, stop editing" satırından önce:

   ```php
   define( 'QRMS_DK_DEMO_SITE', true );
   ```

   Sabit yoksa ön yüz eklenti yokmuş gibi çalışır ve yöneticiye uyarı gösterilir. **Canlı sitede tanımlamayın:** gerçek siparişler kaybolur.
7. Örnek veriyi doldurun: `wp qrms-demo doldur` ya da *Araçlar → Demo verisi*.
8. Demo kullanıcısını açın ve **yalnız "QRMS Demo" rolünü** verin. İkinci bir rol eklemeyin.
9. *AI asistan → Asistan Davranışı → Kullanım Sınırı ve Güvenlik → Günlük mesaj sınırı:* demo için 100 önerilir (varsayılan 2000). Sohbet gerçek Gemini kotanızı harcar.

## Kullanmayın

- Gerçek Firebase servis hesabı
- Gerçek SMTP hesabı
- Gerçek müşteri verisi (ad, telefon, e-posta)

## Örnek veri

- `wp qrms-demo doldur` tekrar çalıştırıldığında çoğaltmaz. `wp qrms-demo temizle` yalnız kendi eklediklerini siler.
- Tarihler günlük WP-Cron ile ileri kaydırılır; analiz ekranları boşalmaz. Trafiği az sitede sunucu cron'u ile `wp-cron.php`'yi günde en az bir kez çağırın.
- Örnek kampanya pasiftir (ürün fiyatları değişmesin diye).
- Demo sitede analiz saklama süresi sepet ve açılış olayları için 31 güne çıkar.
- **Eklentiyi kaldırmadan önce `temizle` çalıştırın.** Kaldırma yalnız rolü siler.

## Demo sitede uygulanan üst sınırlar

Yalnız sabit açıkken ve yönetici dışındakiler için:

- Analiz satırı: IP başına saatte 300, site genelinde günde 5000. Dolunca istekler yanıt vermeyi sürdürür, satır yazılmaz.
- Sohbet: IP başına saatte 30 soru; geçmişin son 8 turu, tur başı 600 karakter. Günlük toplam sınırı yine 9. adımdaki ayardır.

## Bilinen sınırlar

- Sohbet maliyeti sınırlanır, sıfırlanmaz: birkaç IP günlük sınırı doldurup sohbeti gün sonuna kadar kapatabilir. Google tarafında da kota/bütçe sınırı koyun.
- Sayaçlar `REMOTE_ADDR` kullanır. CDN ya da ters vekil arkasında gerçek ziyaretçi IP'si sunucuya iletilmiyorsa sınır tüm ziyaretçilere ortak olur.
- Demo hesabı sohbet Firebase proje kimliğini, splash Wi-Fi şifresini ve giriş ayarındaki özel adresi ekranda görür. Gerçek değer yazmayın.
- Servis Paneli Firebase olmadan yapılandırma uyarısında kalır; örnek çağrı listesi ekrana gelmez.
- Ödül kodu "Sorgula" demo hesabına kapalıdır.
- Canlı sohbet, reçete ve görsel düzenleme pencerelerinde "Kaydet" sonrası yazdığınız metin kutuda kalır; kaydedilmez.

## Ana eklenti güncellenince

Depoda (zip'in içinde test yoktur) yeni ana eklenti zip'ini depo köküne koyup eskisini kaldırın:

```bash
tests/calistir.sh            # tüm testler
tests/kur.sh && php tests/uclar.php   # yalnız yeni uç kontrolü
```

`SINIFLANDIRILMAMIŞ:` satırı çıkarsa o ucu inceleyin. Yeni bir ziyaretçi yazma ucuysa `QRMS_DK_Onyuz` içine kısa devre ekleyin; inceledikten sonra `php tests/uclar.php --yaz`.

## Zip üretme

```bash
build/build-zip.sh
```
