@extends('legal.layout')

@section('title', 'Kebijakan Privasi')
@section('heading', 'Kebijakan Privasi')
@section('description', 'Data apa yang dikumpulkan KapanSaja Laundry, untuk apa, dan bagaimana kami menjaganya.')

@section('content')
    <section>
        <h2>1. Siapa kami</h2>
        <p>KapanSaja Laundry (laundry.kapansaja.com) menyediakan aplikasi kasir dan pelacak cucian untuk usaha laundry. Pertanyaan tentang privasi dapat dikirim ke {{ config('app.support_email') }}.</p>
    </section>

    <section>
        <h2>2. Data yang kami kumpulkan</h2>
        <ul>
            <li><strong>Data akun pemilik usaha:</strong> nama usaha, nama pemilik, nomor WhatsApp, email, kata sandi, dan PIN owner. Kata sandi dan PIN disimpan dalam bentuk hash, bukan teks asli.</li>
            <li><strong>Data operasional yang Anda masukkan:</strong> nota dan item cucian, data pelanggan (nama, nomor WhatsApp, alamat bila diisi, catatan parfum atau alergi), data karyawan (nama, email, gaji, kasbon), absensi beserta lokasi GPS saat absen, biaya, dan foto operasional.</li>
            <li><strong>Data teknis:</strong> alamat IP, jenis peramban, dan cookie sesi yang diperlukan agar Anda tetap masuk dan formulir aman dari pemalsuan permintaan.</li>
            <li><strong>Pesan ke dukungan:</strong> isi percakapan dan email yang Anda kirim kepada kami.</li>
        </ul>
    </section>

    <section>
        <h2>3. Untuk apa data dipakai</h2>
        <ul>
            <li>Menjalankan aplikasi dan fitur yang Anda pilih.</li>
            <li>Mengamankan layanan, termasuk mencegah bot dan percobaan masuk berulang.</li>
            <li>Membantu Anda lewat dukungan pelanggan.</li>
        </ul>
        <p class="mt-2">Kami tidak menjual data Anda maupun data pelanggan Anda.</p>
    </section>

    <section>
        <h2>4. Pihak ketiga yang memproses data</h2>
        <ul>
            <li><strong>Hostinger:</strong> penyedia hosting dan basis data tempat aplikasi berjalan.</li>
            <li><strong>Google reCAPTCHA:</strong> memeriksa apakah pengunjung manusia pada formulir masuk, daftar, dan lupa kata sandi. Berlaku <a href="https://policies.google.com/privacy" target="_blank" rel="noopener">Kebijakan Privasi</a> dan <a href="https://policies.google.com/terms" target="_blank" rel="noopener">Ketentuan</a> Google.</li>
            <li><strong>Analitik pengunjung:</strong> kami mengukur jumlah kunjungan dan klik pada situs ini memakai layanan analitik yang tidak menggunakan cookie pelacak lintas situs.</li>
            <li><strong>Meta (Facebook dan Instagram):</strong> Meta Pixel mengukur hasil iklan kami. Pixel hanya dimuat setelah Anda menyetujui banner cookie, dan menggunakan cookie milik Meta. Anda dapat menolak tanpa kehilangan akses ke situs.</li>
            <li><strong>Crisp:</strong> layanan obrolan dukungan di situs ini. Percakapan Anda diproses oleh Crisp.</li>
            <li><strong>Google (masuk dengan Google), Duitku (pembayaran), dan layanan WhatsApp:</strong> hanya bila fitur tersebut diaktifkan dan Anda menggunakannya.</li>
        </ul>
    </section>

    <section>
        <h2>Cookie dan pengukuran iklan</h2>
        <p>Situs ini memakai cookie sesi dan keamanan yang diperlukan agar Anda tetap masuk dan formulir terlindungi. Cookie pengukuran iklan (Meta Pixel) bersifat opsional: tidak dimuat sebelum Anda menekan "Setuju" pada banner. Pilihan Anda tersimpan di peramban Anda dan dapat dihapus dengan membersihkan data situs.</p>
    </section>

    <section>
        <h2>5. Penyimpanan dan keamanan</h2>
        <ul>
            <li>Koneksi ke situs ini memakai HTTPS.</li>
            <li>Data tiap usaha dipisahkan; satu usaha tidak dapat membuka data usaha lain.</li>
            <li>Foto operasional dihapus otomatis setelah 45 hari.</li>
            <li>Data lain disimpan selama akun Anda aktif dan selama diperlukan untuk menjalankan layanan.</li>
        </ul>
    </section>

    <section>
        <h2>6. Data pelanggan akhir milik Anda</h2>
        <p>Bagi data pelanggan dan karyawan yang Anda masukkan, Andalah yang menentukan tujuannya; kami hanya memprosesnya atas nama Anda. Pastikan Anda telah memberi tahu mereka bahwa datanya dicatat. Halaman nota digital dapat dibuka siapa saja yang memegang tautannya.</p>
    </section>

    <section>
        <h2>7. Hak Anda</h2>
        <p>Anda dapat meminta akses, koreksi, atau penghapusan data Anda dengan menghubungi {{ config('app.support_email') }}. Kami akan menanggapi dalam waktu yang wajar.</p>
    </section>

    <section>
        <h2>8. Perubahan kebijakan</h2>
        <p>Kebijakan ini dapat kami perbarui. Tanggal berlaku terbaru tercantum di bagian atas halaman.</p>
    </section>

    <p>Lihat juga <a href="{{ route('legal.terms') }}">Syarat Layanan</a>.</p>
@endsection
