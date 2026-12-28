@extends('layouts.base')
@section('title', 'KVKK Aydınlatma Metni')
@section('content')
<main class="privacy-page">
<a href="{{ route('home') }}"><img src="{{ asset('assets/brand/mackbear-logo.png') }}?v=2" alt="Mackbear Coffee Co."></a>
<h1>KVKK Aydınlatma Metni</h1>
<p>Bu metin, 6698 sayılı Kişisel Verilerin Korunması Kanunu kapsamında Mackbear Coffee Co. sadakat programında işlenen kişisel veriler hakkında bilgilendirme sağlar.</p>
<h2>İşlenen veriler</h2>
<p>Adınız, soyadınız, kullanıcı adınız, isteğe bağlı olarak paylaştığınız e-posta adresiniz, damga ve ödül işlemleriniz ile oturum güvenliği için gerekli teknik kayıtlar işlenir.</p>
<h2>İşleme amaçları</h2>
<p>Verileriniz sadakat hesabınızı oluşturmak, şubelerdeki damga ve ödül işlemlerini yürütmek, hatalı işlemleri incelemek ve hesabınızın güvenliğini sağlamak amacıyla kullanılır.</p>
<h2>Verilere erişim</h2>
<p>Şube çalışanları, işlem onayı için gerekli bilgilerinize erişebilir. Yönetim yetkisine sahip çalışanlar, görevleri kapsamında müşteri ve işlem kayıtlarını görüntüleyebilir.</p>
<h2>Çerezler</h2>
<p>Uygulama, giriş oturumunuzu ve güvenlik bilgilerinizi korumak için gerekli çerezleri kullanır. "Beni hatırla" seçeneği ve yüklenen uygulama, oturumunuzun açık kalmasını sağlar.</p>
<h2>Haklarınız</h2>
<p>KVKK'nın 11. maddesi uyarınca verilerinize erişme, düzeltilmesini veya silinmesini isteme ve diğer ilgili haklarınızı kullanma talebinizi Mackbear şubelerine iletebilirsiniz.</p>
<a class="btn outline" href="{{ route('home') }}">Geri dön</a>
</main>
@endsection
