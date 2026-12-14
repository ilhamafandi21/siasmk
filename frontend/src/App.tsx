import { useCallback, useEffect, useMemo, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { api, ApiError } from './api';

type Membership = { tenant_id: number; school: string; slug: string; role: string };
type User = { id: number; name: string; username: string; email: string; memberships: Membership[] };
type Row = Record<string, unknown>;
type Page<T> = { data: T[]; current_page?: number; last_page?: number; total?: number };
type Tab = 'overview' | 'academic' | 'students' | 'staff' | 'attendance' | 'assessment' | 'schedule' | 'admission' | 'portal';

const academicResources = [
  ['academic-years', 'Tahun Ajaran'], ['semesters', 'Semester'], ['study-programs', 'Program Keahlian'],
  ['subjects', 'Mata Pelajaran'], ['rooms', 'Ruang'], ['classes', 'Kelas'],
  ['organization-units', 'Organisasi'], ['calendar-events', 'Kalender'],
] as const;

const roleLabels: Record<string, string> = {
  platform_super_admin: 'Super Admin Platform', platform_admin: 'Admin Platform',
  school_administrator: 'Administrator Sekolah', principal: 'Kepala Sekolah',
  vice_principal_curriculum: 'Wakil Kepala Kurikulum', school_tu: 'Tata Usaha',
  school_treasurer: 'Bendahara', teacher: 'Guru', homeroom_teacher: 'Wali Kelas',
  student: 'Siswa', parent_guardian: 'Orang Tua/Wali',
};

const navigation: { id: Tab; label: string; roles?: string[] }[] = [
  { id: 'overview', label: 'Ringkasan' },
  { id: 'academic', label: 'Akademik', roles: ['school_administrator', 'principal', 'vice_principal_curriculum', 'teacher', 'homeroom_teacher', 'school_tu', 'school_treasurer'] },
  { id: 'students', label: 'Data Siswa', roles: ['school_administrator', 'principal', 'school_tu'] },
  { id: 'staff', label: 'Data Guru & Pegawai', roles: ['school_administrator', 'principal', 'school_tu'] },
  { id: 'attendance', label: 'Presensi', roles: ['school_administrator', 'principal', 'vice_principal_curriculum', 'teacher', 'homeroom_teacher', 'student'] },
  { id: 'assessment', label: 'Penilaian', roles: ['school_administrator', 'principal', 'vice_principal_curriculum', 'teacher', 'homeroom_teacher'] },
  { id: 'schedule', label: 'Jadwal', roles: ['school_administrator', 'principal', 'vice_principal_curriculum', 'teacher', 'homeroom_teacher', 'student'] },
  { id: 'admission', label: 'PPDB', roles: ['school_administrator', 'principal', 'school_tu'] },
  { id: 'portal', label: 'Portal', roles: ['student', 'parent_guardian'] },
];

function errorMessage(error: unknown): string {
  if (error instanceof ApiError) return error.message;
  return error instanceof Error ? error.message : 'Terjadi kesalahan yang tidak diketahui.';
}

function App() {
  const [token, setToken] = useState<string | null>(() => sessionStorage.getItem('siasmk_token'));
  const [user, setUser] = useState<User | null>(() => {
    const value = sessionStorage.getItem('siasmk_user');
    return value ? JSON.parse(value) as User : null;
  });
  const [tenantSlug, setTenantSlug] = useState<string>(() => sessionStorage.getItem('siasmk_tenant') ?? '');
  const [tab, setTab] = useState<Tab>('overview');
  const [health, setHealth] = useState<'checking' | 'online' | 'offline'>('checking');
  const [notice, setNotice] = useState('');
  const [busy, setBusy] = useState(false);
  const [identifier, setIdentifier] = useState('');
  const [password, setPassword] = useState('');
  const [claimToken, setClaimToken] = useState('');
  const [rows, setRows] = useState<Row[]>([]);
  const [resource, setResource] = useState<string>('academic-years');
  const [search, setSearch] = useState('');
  const [qrToken, setQrToken] = useState('');

  const activeMembership = useMemo(() => user?.memberships.find((item) => item.slug === tenantSlug), [user, tenantSlug]);
  const roles = useMemo(() => user?.memberships.filter((item) => item.slug === tenantSlug).map((item) => item.role) ?? [], [user, tenantSlug]);

  useEffect(() => {
    api<{ status: string }>('/health').then((data) => setHealth(data.status === 'ok' ? 'online' : 'offline')).catch(() => setHealth('offline'));
  }, []);

  const loadData = useCallback(async () => {
    if (!token || !tenantSlug) return;
    setBusy(true);
    setNotice('');
    try {
      let path = '';
      if (tab === 'academic') path = `/school/academic/${resource}`;
      if (tab === 'students') path = '/school/students';
      if (tab === 'staff') path = '/school/staff';
      if (tab === 'attendance') path = roles.includes('student') ? '/school/student-portal/attendance' : '/school/attendance/sessions';
      if (tab === 'assessment') path = roles.includes('student') ? '/school/student-portal/grades' : '/school/assessments';
      if (tab === 'schedule') path = roles.includes('student') ? '/school/student-portal/schedule' : '/school/schedule';
      if (tab === 'admission') path = '/school/admission/periods';
      if (tab === 'portal') path = roles.includes('parent_guardian') ? '/school/parent-portal/children' : '/school/student-portal/profile';
      if (!path) { setRows([]); setBusy(false); return; }
      const result = await api<Page<Row> | { data: Row[] } | Row>(path + (search ? `?search=${encodeURIComponent(search)}` : ''), { token, tenantSlug });
      if ('data' in result && Array.isArray(result.data)) setRows(result.data);
      else setRows([result as Row]);
    } catch (error) {
      setNotice(errorMessage(error));
      setRows([]);
    } finally {
      setBusy(false);
    }
  }, [token, tenantSlug, tab, resource, search, roles]);

  useEffect(() => { void loadData(); }, [loadData]);

  async function login(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setNotice('');
    try {
      const result = await api<{ access_token: string; user: User }>('/auth/login', { method: 'POST', body: { identifier, password, device_name: 'SIASMK Web' } });
      setToken(result.access_token);
      setUser(result.user);
      sessionStorage.setItem('siasmk_token', result.access_token);
      sessionStorage.setItem('siasmk_user', JSON.stringify(result.user));
      if (result.user.memberships.length === 1) {
        const slug = result.user.memberships[0].slug;
        setTenantSlug(slug);
        sessionStorage.setItem('siasmk_tenant', slug);
      }
      setPassword('');
    } catch (error) { setNotice(errorMessage(error)); }
    finally { setBusy(false); }
  }

  async function claimPortal(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    try {
      await api('/school/portal/claim', { method: 'POST', token, tenantSlug, body: { token: claimToken } });
      setNotice('Akun portal berhasil dihubungkan. Silakan keluar lalu masuk kembali agar peran terbaru dimuat.');
      setClaimToken('');
    } catch (error) { setNotice(errorMessage(error)); }
    finally { setBusy(false); }
  }

  function chooseTenant(slug: string) {
    setTenantSlug(slug);
    sessionStorage.setItem('siasmk_tenant', slug);
    setTab('overview');
  }

  function logout() {
    if (token) void api('/auth/logout', { method: 'POST', token }).catch(() => undefined);
    sessionStorage.removeItem('siasmk_token');
    sessionStorage.removeItem('siasmk_user');
    sessionStorage.removeItem('siasmk_tenant');
    setToken(null); setUser(null); setTenantSlug(''); setRows([]);
  }

  async function submitJson(path: string, body: Row) {
    if (!token || !tenantSlug) return;
    setBusy(true); setNotice('');
    try {
      await api(path, { method: 'POST', token, tenantSlug, body });
      setNotice('Data berhasil disimpan.');
      await loadData();
    } catch (error) { setNotice(errorMessage(error)); }
    finally { setBusy(false); }
  }

  async function issueQr(sessionId: number) {
    if (!token || !tenantSlug) return;
    try {
      const result = await api<{ token: string; expires_at: string }>(`/school/attendance/sessions/${sessionId}/qr`, { method: 'POST', token, tenantSlug, body: { ttl_seconds: 60 } });
      setQrToken(result.token);
      setNotice(`QR token berlaku sampai ${new Date(result.expires_at).toLocaleTimeString('id-ID')}.`);
    } catch (error) { setNotice(errorMessage(error)); }
  }

  const isStudent = roles.includes('student');
  const isParent = roles.includes('parent_guardian');

  if (!token || !user) {
    return <main className="auth-shell"><section className="auth-panel">
      <div className="brand"><span className="brand-mark">S</span><span>SIASMK</span></div>
      <p className="eyebrow">SCHOOL INFORMATION & ACADEMIC MANAGEMENT</p>
      <h1>Kelola sekolah vokasi dalam satu sistem.</h1>
      <p className="muted">Masuk dengan akun sekolah atau akun platform yang telah terdaftar.</p>
      <form onSubmit={login} className="form-stack">
        <label>Username atau email<input value={identifier} onChange={(e) => setIdentifier(e.target.value)} autoComplete="username" required /></label>
        <label>Password<input type="password" value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="current-password" required /></label>
        <button disabled={busy}>{busy ? 'Memproses…' : 'Masuk'}</button>
      </form>
      {notice && <p className="notice error">{notice}</p>}
      <p className="footnote">API: {health === 'online' ? 'Terhubung' : health === 'checking' ? 'Memeriksa…' : 'Tidak tersedia'}</p>
    </section></main>;
  }

  if (!tenantSlug || !activeMembership) {
    return <main className="auth-shell"><section className="auth-panel">
      <div className="brand"><span className="brand-mark">S</span><span>SIASMK</span></div>
      <h1>Pilih sekolah</h1><p className="muted">Pilih sekolah yang sudah terhubung atau klaim undangan portal dari sekolah.</p>
      {user.memberships.map((membership) => <button className="school-choice" key={membership.slug} onClick={() => chooseTenant(membership.slug)}><span><strong>{membership.school}</strong><small>{roleLabels[membership.role] ?? membership.role}</small></span><span>→</span></button>)}
      <form onSubmit={claimPortal} className="form-stack claim-form">
        <label>Slug sekolah<input value={tenantSlug} onChange={(e) => setTenantSlug(e.target.value)} placeholder="contoh: smkn1" required /></label>
        <label>Token undangan portal<input value={claimToken} onChange={(e) => setClaimToken(e.target.value)} required /></label>
        <button disabled={busy}>Klaim undangan</button>
      </form>
      {notice && <p className="notice">{notice}</p>}<button className="secondary-button" onClick={logout}>Keluar</button>
    </section></main>;
  }

  const visibleNavigation = navigation.filter((item) => item.id === 'overview' || item.roles?.some((role) => roles.includes(role)));

  return <div className="app-layout">
    <aside className="sidebar">
      <div className="brand"><span className="brand-mark">S</span><span>SIASMK</span></div>
      <div className="school-switch"><small>SEKOLAH AKTIF</small><strong>{activeMembership.school}</strong><span>{roles.map((role) => roleLabels[role] ?? role).join(' · ')}</span></div>
      <nav>{visibleNavigation.map((item) => <button key={item.id} className={tab === item.id ? 'nav-item active' : 'nav-item'} onClick={() => setTab(item.id)}>{item.label}</button>)}</nav>
      <div className="sidebar-bottom"><span className="health"><i className={health === 'online' ? 'health-dot health-dot-online' : 'health-dot'} />{health === 'online' ? 'API online' : 'API check'}</span><button className="logout-button" onClick={logout}>Keluar</button></div>
    </aside>

    <main className="workspace">
      <header className="workspace-header"><div><p className="eyebrow">SISTEM INFORMASI AKADEMIK & MANAJEMEN SMK</p><h1>{navigation.find((item) => item.id === tab)?.label ?? 'Ringkasan'}</h1></div><div className="user-chip"><span className="avatar">{user.name.slice(0, 1).toUpperCase()}</span><span><strong>{user.name}</strong><small>{user.email}</small></span></div></header>
      {notice && <div className="notice">{notice}<button onClick={() => setNotice('')}>×</button></div>}

      {tab === 'overview' && <section className="welcome-card"><p className="eyebrow">SELAMAT DATANG</p><h2>{user.name}</h2><p>Anda sedang mengakses <strong>{activeMembership.school}</strong>. Data operasional sekolah dipisahkan pada database khusus sekolah ini.</p><div className="overview-stats"><div><small>Peran aktif</small><strong>{roles.map((role) => roleLabels[role] ?? role).join(', ')}</strong></div><div><small>Status API</small><strong>{health === 'online' ? 'Terhubung' : 'Memeriksa'}</strong></div><div><small>Isolasi data</small><strong>Database per sekolah</strong></div></div></section>}

      {tab === 'academic' && <section className="data-panel"><div className="panel-toolbar"><select value={resource} onChange={(e) => setResource(e.target.value)}>{academicResources.map(([id, label]) => <option key={id} value={id}>{label}</option>)}</select><input placeholder="Cari data…" value={search} onChange={(e) => setSearch(e.target.value)} /><button className="secondary-button" onClick={() => void loadData()}>Muat ulang</button></div><DataTable rows={rows} busy={busy} />{roles.some((role) => ['school_administrator', 'principal', 'vice_principal_curriculum'].includes(role)) && <ResourceForm resource={resource} busy={busy} onSubmit={(body) => void submitJson(`/school/academic/${resource}`, body)} />}</section>}

      {tab === 'students' && <section className="data-panel"><div className="panel-toolbar"><input placeholder="Cari nama / NIS…" value={search} onChange={(e) => setSearch(e.target.value)} /><button className="secondary-button" onClick={() => void loadData()}>Muat ulang</button></div><DataTable rows={rows} busy={busy} /><SimpleForm title="Tambah siswa" fields={['student_number|Nomor induk siswa','national_student_number|NISN','full_name|Nama lengkap','gender|Jenis kelamin','birth_date|Tanggal lahir|date','phone|Telepon','email|Email','address|Alamat']} onSubmit={(body) => void submitJson('/school/students', body)} busy={busy} /></section>}

      {tab === 'staff' && <section className="data-panel"><div className="panel-toolbar"><input placeholder="Cari pegawai…" value={search} onChange={(e) => setSearch(e.target.value)} /><button className="secondary-button" onClick={() => void loadData()}>Muat ulang</button></div><DataTable rows={rows} busy={busy} /><SimpleForm title="Tambah guru / pegawai" fields={['employee_number|Nomor pegawai','full_name|Nama lengkap','staff_type|Jenis (teacher/administrative/support)','email|Email','phone|Telepon','joined_on|Tanggal bergabung|date']} onSubmit={(body) => void submitJson('/school/staff', body)} busy={busy} /></section>}

      {tab === 'attendance' && <section className="data-panel">{isStudent ? <DataTable rows={rows} busy={busy} /> : <><div className="panel-toolbar"><button className="secondary-button" onClick={() => void loadData()}>Muat ulang sesi</button></div><DataTable rows={rows} busy={busy} actions={(row) => <button className="small-button" onClick={() => void issueQr(Number(row.id))}>Buat QR</button>} /><SimpleForm title="Buat sesi presensi" fields={['academic_class_id|ID kelas|number','subject_id|ID mata pelajaran (opsional)|number','attendance_date|Tanggal|date','session_type|Jenis (daily/subject/practical/pkl)']} onSubmit={(body) => void submitJson('/school/attendance/sessions', body)} busy={busy} />{qrToken && <div className="token-panel"><small>Token QR (berlaku 60 detik)</small><code>{qrToken}</code></div>}</>}</section>}

      {tab === 'assessment' && <section className="data-panel"><div className="panel-toolbar"><button className="secondary-button" onClick={() => void loadData()}>Muat ulang</button></div><DataTable rows={rows} busy={busy} />{!isStudent && <SimpleForm title="Buat penilaian" fields={['academic_class_id|ID kelas|number','subject_id|ID mata pelajaran|number','semester_id|ID semester|number','title|Judul penilaian','assessment_type|Jenis (quiz/assignment/project/midterm/final/practical)','assessment_date|Tanggal|date','maximum_score|Nilai maksimum|number']} onSubmit={(body) => void submitJson('/school/assessments', body)} busy={busy} />}</section>}

      {tab === 'schedule' && <section className="data-panel"><div className="panel-toolbar"><button className="secondary-button" onClick={() => void loadData()}>Muat ulang</button></div><DataTable rows={rows} busy={busy} />{!isStudent && <SimpleForm title="Tambah jadwal (draft)" fields={['academic_year_id|ID tahun ajaran|number','academic_class_id|ID kelas|number','subject_id|ID mata pelajaran|number','teacher_staff_id|ID guru|number','room_id|ID ruang|number','day_of_week|Hari (1-7)|number','period_number|Jam ke-|number','starts_at|Mulai (HH:MM)','ends_at|Selesai (HH:MM)']} onSubmit={(body) => void submitJson('/school/schedule', body)} busy={busy} />}</section>}

      {tab === 'admission' && <section className="data-panel"><div className="panel-toolbar"><button className="secondary-button" onClick={() => void loadData()}>Muat ulang PPDB</button></div><DataTable rows={rows} busy={busy} /><SimpleForm title="Buat periode PPDB" fields={['name|Nama periode','academic_year_id|ID tahun ajaran|number','opens_on|Tanggal buka|date','closes_on|Tanggal tutup|date','selection_method|Metode (manual/score/quota/affirmation)']} onSubmit={(body) => void submitJson('/school/admission/periods', body)} busy={busy} /></section>}

      {tab === 'portal' && <section className="data-panel"><DataTable rows={rows} busy={busy} /><p className="muted">{isParent ? 'Data anak hanya ditampilkan jika hubungan wali diverifikasi dan akses portal diaktifkan sekolah.' : 'Portal siswa menampilkan data milik akun siswa yang telah diverifikasi.'}</p></section>}
      <footer className="app-footer"><span>SIASMK · Development build</span><span>Data sekolah terisolasi · Hak akses berbasis peran</span></footer>
    </main>
  </div>;
}

function DataTable({ rows, busy, actions }: { rows: Row[]; busy: boolean; actions?: (row: Row) => ReactNode }) {
  if (busy && rows.length === 0) return <div className="empty-state">Memuat data…</div>;
  if (!rows.length) return <div className="empty-state">Belum ada data untuk ditampilkan.</div>;
  const keys = Object.keys(rows[0]).filter((key) => !['metadata', 'application_data', 'selection_configuration', 'settings'].includes(key)).slice(0, 7);
  return <div className="table-wrap"><table><thead><tr>{keys.map((key) => <th key={key}>{key.replaceAll('_', ' ')}</th>)}{actions && <th>Aksi</th>}</tr></thead><tbody>{rows.map((row, index) => <tr key={String(row.id ?? index)}>{keys.map((key) => <td key={key}>{String(row[key] ?? '—')}</td>)}{actions && <td>{actions(row)}</td>}</tr>)}</tbody></table></div>;
}

function ResourceForm({ resource, busy, onSubmit }: { resource: string; busy: boolean; onSubmit: (body: Row) => void }) {
  const fields: Record<string, string[]> = {
    'academic-years': ['name|Nama tahun ajaran','starts_on|Tanggal mulai|date','ends_on|Tanggal selesai|date','status|Status (planned/active/closed)'],
    semesters: ['academic_year_id|ID tahun ajaran|number','name|Nama semester','term_number|Nomor semester|number','starts_on|Tanggal mulai|date','ends_on|Tanggal selesai|date'],
    'study-programs': ['code|Kode program','name|Nama program','competency_group|Bidang keahlian','curriculum_reference|Referensi kurikulum'],
    subjects: ['code|Kode mata pelajaran','name|Nama mata pelajaran','subject_group|Kelompok','default_weekly_hours|Jam per minggu|number'],
    rooms: ['code|Kode ruang','name|Nama ruang','room_type|Jenis ruang','capacity|Kapasitas|number'],
    classes: ['academic_year_id|ID tahun ajaran|number','study_program_id|ID program keahlian|number','default_room_id|ID ruang|number','name|Nama kelas','grade_level|Tingkat (10-13)|number','capacity|Kapasitas|number'],
    'organization-units': ['code|Kode unit','name|Nama unit','unit_type|Jenis unit','sort_order|Urutan|number'],
    'calendar-events': ['title|Nama kegiatan','event_type|Jenis kegiatan','starts_on|Tanggal mulai|date','ends_on|Tanggal selesai|date','description|Deskripsi'],
  };
  return <SimpleForm key={resource} title="Tambah data akademik" fields={fields[resource] ?? []} onSubmit={onSubmit} busy={busy} />;
}

function SimpleForm({ title, fields, onSubmit, busy }: { title: string; fields: string[]; onSubmit: (body: Row) => void; busy: boolean }) {
  const [values, setValues] = useState<Record<string, string>>({});
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    const body: Row = {};
    for (const [key, value] of Object.entries(values)) {
      if (value === '') continue;
      body[key] = ['academic_year_id','study_program_id','default_room_id','grade_level','capacity','default_weekly_hours','term_number','sort_order','day_of_week','period_number','subject_id','teacher_staff_id','room_id'].includes(key) ? Number(value) : value;
    }
    onSubmit(body);
  }
  return <form className="inline-form" onSubmit={submit}><h3>{title}</h3><div className="form-grid">{fields.map((field) => { const [name, label, type] = field.split('|'); return <label key={name}>{label}<input type={type ?? 'text'} value={values[name] ?? ''} onChange={(e) => setValues((current) => ({ ...current, [name]: e.target.value }))} required={!['study_program_id','default_room_id','subject_id','teacher_staff_id','room_id','competency_group','curriculum_reference','phone','email','description'].includes(name)} /></label>; })}</div><button disabled={busy}>Simpan</button></form>;
}

export default App;
