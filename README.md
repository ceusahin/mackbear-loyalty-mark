# Mackbear Sadakat Sistemi

Mackbear Coffee Co. Serdivan ve Çark şubeleri için Laravel ve MySQL ile geliştirilmiş monolitik sadakat damga sistemi. Müşteri uygulaması PWA olarak telefona yüklenebilir.

## cPanel kurulumu

Gereksinim: PHP 8.3 veya üzeri, PDO MySQL, cURL, mbstring, OpenSSL, Fileinfo ve HTTPS.

1. cPanel'de **MySQL Veritabanları** bölümünden bir veritabanı ve kullanıcı oluşturun. Kullanıcıya bu veritabanında tüm yetkileri verin.
2. `dist/mackbear-cpanel.zip` dosyasını cPanel ana dizininize yükleyin ve arşivi `mackbear` klasörüne çıkarın. Sonuç `/home/KULLANICI/mackbear/artisan` şeklinde olmalıdır.
3. Alan adınızın veya `sadakat.alanadiniz.com` gibi bir alt alan adının **Document Root** ayarını `/home/KULLANICI/mackbear/public` olarak belirleyin.
4. Alan adı için SSL sertifikasını etkinleştirin.
5. İsteğe bağlı olarak phpMyAdmin'de oluşturduğunuz veritabanını seçip `mackbear/database/mackbear-install.sql` dosyasını içe aktarın. Bu adımı atlarsanız kurulum ekranı tabloları kendisi oluşturur.
6. Tarayıcıda `https://alanadiniz.com/install.php` adresini açın. Kurulum anahtarını `dist/mackbear-kurulum-anahtari.txt` dosyasından alın.
7. Veritabanı bilgilerini girin ve ilk yönetici hesabını oluşturun. Kurulum tamamlandığında kurulum ekranı kapanır.
8. `https://alanadiniz.com/panel/giris` adresinden yönetici olarak giriş yapın. **Çalışanlar** bölümünden Serdivan ve Çark kasiyerlerini oluşturun. **Şubeler ve QR kodlar** bölümünden her şubenin QR kodunu yazdırın.

Alan adının kök dizinini değiştiremiyorsanız uygulamanın tamamını yine `/home/KULLANICI/mackbear` içinde tutun ve yalnızca `mackbear/public` klasörünün **içeriğini** (gizli `.htaccess` dahil) `public_html` klasörüne kopyalayın. Uygulama bu yerleşimi otomatik olarak tanır.

`storage` ve `bootstrap/cache` klasörleri PHP tarafından yazılabilir olmalıdır. Kurulum sırasında uygulama ana klasörüne `.env` dosyası yazılır.

Canlı pakette yerel demo hesapları bulunmaz. Kurulum anahtarını içeren paket bilgilerini başkalarıyla paylaşmayın.

## Yerel geliştirme

```powershell
composer install
php artisan migrate --seed
php artisan mackbear:demo
php artisan serve --host=127.0.0.1 --port=8000
```

Yerel demo kullanıcıları: `admin`, `serdivan`, `cark`, `musteri`. Ortak şifre: `Mackbear123!`.

- Müşteri: `http://127.0.0.1:8000/giris`
- Yönetim: `http://127.0.0.1:8000/panel/giris`

Testler:

```powershell
php artisan test
```

Yeni kurulum paketi:

```powershell
php scripts/package.php
```

## Çalışma kuralları

- Damgalar tüm şubelerde ortak kullanılır.
- Varsayılan olarak 10 damga, 1 ücretsiz içecek kazandırır. Yönetici bu kuralı değiştirebilir.
- Onay istekleri varsayılan olarak 5 dakika geçerlidir.
- Kasa paneli ve müşteri ekranı kısa aralıklarla sunucuyu kontrol eder; ek bir WebSocket servisi gerekmez.
- iPhone'da ana ekrana eklenen PWA, Safari'den ayrı oturum kullanabilir. Bu durumda müşteri PWA içinde bir kez giriş yapar.
