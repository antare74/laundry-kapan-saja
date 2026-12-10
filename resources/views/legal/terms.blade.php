@extends('legal.layout')

@section('title', 'Syarat Layanan')
@section('heading', 'Syarat Layanan')
@section('description', 'Syarat penggunaan aplikasi kasir dan pelacak cucian KapanSaja Laundry untuk usaha laundry.')

@section('content')
    <section>
        <h2>1. Tentang layanan</h2>
        <p>KapanSaja Laundry (laundry.kapansaja.com) adalah aplikasi web untuk usaha laundry: mencatat nota, melacak tahap cuci dan posisi rak, mengirim tautan nota digital kepada pelanggan, mengelola antar-jemput, absensi, gaji karyawan, dan laporan. Layanan dapat dihubungi melalui {{ config('app.support_email') }}.</p>
    </section>

    <section>
        <h2>2. Akun dan keamanan</h2>
        <ul>
            <li>Akun dibuat oleh pemilik usaha. Anda wajib memberi data yang benar dan menjaga kerahasiaan kata sandi dan PIN owner.</li>
            <li>Anda bertanggung jawab atas semua tindakan yang dilakukan melalui akun Anda dan akun staf yang Anda buat.</li>
            <li>Segera hubungi kami bila Anda menduga akun diakses orang lain.</li>
        </ul>
    </section>

    <section>
        <h2>3. Masa percobaan dan langganan</h2>
        <ul>
            <li>Bulan pertama gratis tanpa kartu kredit. Tarif setelah itu mengikuti halaman <a href="{{ route('landing') }}#harga">Harga</a> pada saat Anda berlangganan.</li>
            <li>Saat ini pembayaran online belum tersedia. Perpanjangan dilakukan dengan menghubungi {{ config('app.support_email') }}.</li>
            <li>Setelah masa aktif habis, ada masa tenggang 3 hari. Sesudahnya akses ke toko Anda dapat dikunci sampai langganan diperpanjang.</li>
        </ul>
    </section>

    <section>
        <h2>4. Data usaha dan data pelanggan Anda</h2>
        <ul>
            <li>Data yang Anda masukkan ke aplikasi (nota, pelanggan, karyawan, laporan) tetap milik Anda. Kami memprosesnya hanya untuk menjalankan layanan ini.</li>
            <li>Anda bertanggung jawab memberi tahu pelanggan dan karyawan Anda bahwa data mereka dicatat, serta memiliki dasar yang sah untuk mencatatnya.</li>
            <li>Tautan nota digital dapat dibuka siapa saja yang memegang tautannya. Bagikan hanya kepada pelanggan yang bersangkutan.</li>
        </ul>
    </section>

    <section>
        <h2>5. Penggunaan yang tidak diperbolehkan</h2>
        <ul>
            <li>Mengakses data usaha lain, atau mencoba menembus pembatasan keamanan.</li>
            <li>Mengirim spam, memakai aplikasi untuk tujuan melanggar hukum, atau membebani sistem secara berlebihan.</li>
            <li>Menggandakan atau menjual kembali layanan tanpa izin tertulis.</li>
        </ul>
    </section>

    <section>
        <h2>6. Ketersediaan layanan</h2>
        <p>Kami berupaya menjaga layanan tetap berjalan, tetapi tidak menjamin layanan bebas gangguan atau bebas kesalahan. Pemeliharaan dapat dilakukan sewaktu-waktu dan bila memungkinkan akan kami umumkan.</p>
    </section>

    <section>
        <h2>7. Batasan tanggung jawab</h2>
        <p>Sejauh diizinkan hukum, kami tidak bertanggung jawab atas kerugian tidak langsung, kehilangan keuntungan, atau kehilangan data yang timbul dari penggunaan atau ketidakmampuan menggunakan layanan. Anda tetap disarankan menyimpan salinan laporan penting Anda.</p>
    </section>

    <section>
        <h2>8. Penghentian</h2>
        <p>Anda dapat berhenti kapan saja dengan menghubungi kami. Kami dapat menangguhkan akun yang melanggar syarat ini atau yang langganannya telah berakhir.</p>
    </section>

    <section>
        <h2>9. Perubahan syarat dan hukum yang berlaku</h2>
        <p>Syarat ini dapat kami perbarui. Tanggal berlaku terbaru tercantum di bagian atas halaman. Syarat ini tunduk pada hukum Republik Indonesia.</p>
    </section>

    <p>Lihat juga <a href="{{ route('legal.privacy') }}">Kebijakan Privasi</a>.</p>
@endsection
