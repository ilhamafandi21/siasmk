const modules = [
  { title: 'Akademik', description: 'Kalender, kurikulum, jadwal, kelas, dan rombongan belajar', status: 'Fondasi' },
  { title: 'Kesiswaan', description: 'PPDB, data siswa, mutasi, kenaikan kelas, dan alumni', status: 'Direncanakan' },
  { title: 'Pembelajaran', description: 'Presensi, penilaian, tugas, ujian, PKL, dan UKK', status: 'Direncanakan' },
  { title: 'Tata Usaha', description: 'Persuratan, arsip, dokumen, dan layanan administrasi', status: 'Direncanakan' },
  { title: 'Keuangan', description: 'Kas, anggaran, akuntansi, tagihan, dan pembayaran', status: 'Direncanakan' },
  { title: 'Sarana & Aset', description: 'Inventaris, pemeliharaan, fasilitas, dan perpustakaan', status: 'Direncanakan' },
];

export default function App() {
  return (
    <main className="shell">
      <header className="topbar">
        <a className="brand" href="/" aria-label="SIASMK beranda">
          <span className="brand-mark">S</span>
          <span>SIASMK</span>
        </a>
        <span className="environment">DEVELOPMENT FOUNDATION</span>
      </header>

      <section className="hero">
        <p className="eyebrow">SCHOOL MANAGEMENT PLATFORM</p>
        <h1>Satu platform untuk<br /><span>operasional sekolah vokasi.</span></h1>
        <p className="intro">
          Sistem akademik dan manajemen SMK dengan isolasi data per sekolah,
          alur kerja terkontrol, dan fondasi integrasi nasional.
        </p>
        <div className="hero-meta">
          <span><i /> API foundation online</span>
          <span>Multi-tenant architecture</span>
          <span>Bahasa Indonesia</span>
        </div>
      </section>

      <section className="section-heading">
        <div>
          <p className="eyebrow">PLATFORM MODULES</p>
          <h2>Ruang lingkup sistem</h2>
        </div>
        <span className="counter">06 MODULE AREAS</span>
      </section>

      <section className="module-grid" aria-label="Area modul SIASMK">
        {modules.map((module, index) => (
          <article className="module-card" key={module.title}>
            <div className="module-number">{String(index + 1).padStart(2, '0')}</div>
            <div>
              <h3>{module.title}</h3>
              <p>{module.description}</p>
            </div>
            <span className={module.status === 'Fondasi' ? 'status status-foundation' : 'status'}>{module.status}</span>
          </article>
        ))}
      </section>

      <footer>
        <span>SIASMK · Sistem Informasi Akademik dan Manajemen SMK</span>
        <span>Development build · Not for production</span>
      </footer>
    </main>
  );
}
