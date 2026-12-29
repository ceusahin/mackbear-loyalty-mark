# Mackbear Sadakat Sistemi

Mackbear Coffee Co. Serdivan ve Çark şubeleri için Laravel ve MySQL ile geliştirilmiş monolitik sadakat damga sistemi. Müşteri uygulaması PWA olarak telefona yüklenebilir.

## cPanel kurulumu

Gereksinim: PHP 8.3 veya üzeri, PDO MySQL, cURL, mbstring, OpenSSL, Fileinfo ve HTTPS.

1. cPanel'de **MySQL Veritabanları** bölümünden bir veritabanı ve kullanıcı oluşturun. Kullanıcıya bu veritabanında tüm yetkileri verin.
2. `dist/mackbear-cpanel.zip` dosyasını cPanel ana dizininize yükleyin ve arşivi `mackbear` klasörüne çıkarın. Sonuç `/home/KULLANICI/mackbear/artisan` şeklinde olmalıdır.
3. Alan adınızın veya `sadakat.alanadiniz.com` gibi bir alt alan adının **Document Root** ayarını `/home/KULLANICI/mackbear/public` olarak belirleyin.
4. Alan adı için SSL sertifikasını etkinleştirin.
5. İsteğe bağlı olarak phpMyAdmin'de oluşturduğunuz veritabanını seçip `mackbear/database/mackbear-install.sql` dosyasını içe aktarın. Bu adımı atlarsanız tablolar ana yöneticinin çalıştıracağı migration işlemiyle oluşturulur.
6. `https://alanadiniz.com/panel/giris` adresinden `baesdigital` ana yönetici hesabıyla giriş yapın.
7. Boş veritabanıyla başladıysanız ilk ana yönetici girişinde migration dosyaları otomatik çalışır. Bu işlem şubeleri, ana yöneticiyi, şube yöneticilerini ve kasiyerleri oluşturur. SQL dosyasını içe aktardıysanız bu hesaplar zaten hazırdır.
8. **Çalışanlar** bölümünden şube yöneticilerini ve kasiyerleri yönetin. **Şubeler ve QR kodlar** bölümünden yeni şube ekleyin ve QR kodları yazdırın. Şube yöneticileri yalnızca kendi şubelerini yönetir.

Alan adının kök dizinini değiştiremiyorsanız uygulamanın tamamını yine `/home/KULLANICI/mackbear` içinde tutun ve yalnızca `mackbear/public` klasörünün **içeriğini** (gizli `.htaccess` dahil) `public_html` klasörüne kopyalayın. Uygulama bu yerleşimi otomatik olarak tanır.

`storage` ve `bootstrap/cache` klasörleri PHP tarafından yazılabilir olmalıdır.

Canlı pakette yerel demo hesapları bulunmaz. Paket canlı veritabanı bilgilerini içerdiği için bu paketi başkalarıyla paylaşmayın.

## Yerel ve canlı ortam ayarları

- Yerel bilgisayarda (Windows) uygulama `.env` dosyasını kullanır.
- Canlı Linux sunucusunda (cPanel) uygulama otomatik olarak `.env.production` dosyasını kullanır.
- `php scripts/package.php` yalnızca canlı ortam ayarlarını pakete ekler. Yerel `.env` dosyası pakete dahil edilmez.

Her iki dosya da Git dışında tutulur. Canlı veritabanı bilgilerini yalnızca `.env.production` içinde, yerel bilgileri yalnızca `.env` içinde değiştirin. `.env.production` içindeki `APP_URL` boşsa uygulama sitenin açıldığı alan adını HTTPS olarak kullanır.

Tek bir komutu diğer ortamda çalıştırmak için `--env=production` kullanılabilir. Örneğin: `php artisan migrate:status --env=production`.

## İlk yönetici ve çalışan hesapları

Migration şu hesapları oluşturur:

- `baesdigital`: ana yönetici
- `serdivan.yonetici`, `cark.yonetici`: şube yöneticileri
- `serdivan.kasiyer`, `cark.kasiyer`: kasiyerler

Bu hesapların şifreleri daha sonra değiştirilebilir. Migration yalnızca bir kez çalışır ve sonraki güncellemelerde değiştirilmiş şifreleri korur.

## Web üzerinden veritabanı güncelleme

Genel yönetici hesabı yazılımcıya aittir. Yalnızca bu hesap, paneldeki **Database Migration** menüsünden bekleyen migration dosyalarını çalıştırabilir. Daha önce çalıştırılmış dosyalar tekrar çalıştırılmaz ve mevcut veriler korunur.

Boş bir veritabanında `https://alanadiniz.com/panel/giris` adresinden `baesdigital` hesabıyla giriş yapın. Uygulama tüm migration dosyalarını otomatik çalıştırır, başlangıç şubelerini ve ilk hesapları veritabanına kaydeder ve yönetim panelini açar. Sonraki girişler veritabanındaki hesapla yapılır.

## Yerel geliştirme

```powershell
composer install
php artisan migrate --seed
php artisan mackbear:demo
php artisan serve --host=127.0.0.1 --port=8000
```

Yerel demo kullanıcıları: `admin` (ana yönetici), `admin.serdivan` (Serdivan yöneticisi), `admin.cark` (Çark yöneticisi), `serdivan`, `cark`, `musteri`. Ortak şifre: `Mackbear123!`.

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

- Müşteriler tek hesapla giriş yapar ve tüm şubelerde ortak bir damga kartı kullanır. QR kodla gönderilen onay isteği, kodu okutulan şubenin paneline düşer.
- Varsayılan olarak 10 damga, 1 ücretsiz içecek kazandırır. Yeni müşteri hesapları varsayılan olarak 2 başlangıç damgasıyla açılır. Ödül kullanıldıktan sonra kart yine bu başlangıç damgasına döner. Ortak kartın kurallarını ve başlangıç damgasını ana yönetici değiştirir.
- Onay istekleri varsayılan olarak 5 dakika geçerlidir.
- Kasa paneli ve müşteri ekranı kısa aralıklarla sunucuyu kontrol eder; ek bir WebSocket servisi gerekmez.
- iPhone'da ana ekrana eklenen PWA, Safari'den ayrı oturum kullanabilir. Bu durumda müşteri PWA içinde bir kez giriş yapar.
