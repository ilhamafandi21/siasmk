import { useCallback, useEffect, useMemo, useState } from 'react';
import type { FormEvent, ReactNode } from 'react';
import { api, ApiError } from './api';

type Membership = { tenant_id: number; school: string; slug: string; role: string };
type User = { id: number; name: string; username: string; email: string; memberships: Membership[]; platform_roles?: string[]; mfa_enabled?: boolean };
type Row = Record<string, unknown>;
type Page<T> = { data: T[]; current_page?: number; last_page?: number; total?: number };
type Tab = 'overview' | 'accessControl' | 'academic' | 'students' | 'staff' | 'attendance' | 'assessment' | 'schedule' | 'admission' | 'portal' | 'reportCards' | 'finance' | 'hr' | 'assets' | 'office' | 'library' | 'privacy' | 'integrations' | 'dapodik' | 'learning' | 'studentLearning';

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
  { id: 'accessControl', label: 'Hak Akses Role', roles: ['school_administrator'] },
  { id: 'academic', label: 'Akademik', roles: ['school_administrator', 'principal', 'vice_principal_curriculum', 'teacher', 'homeroom_teacher', 'school_tu', 'school_treasurer'] },
  { id: 'students', label: 'Data Siswa', roles: ['school_administrator', 'principal', 'school_tu'] },
  { id: 'staff', label: 'Data Guru & Pegawai', roles: ['school_administrator', 'principal', 'school_tu'] },
  { id: 'attendance', label: 'Presensi', roles: ['school_administrator', 'principal', 'vice_principal_curriculum', 'teacher', 'homeroom_teacher', 'student'] },
  { id: 'assessment', label: 'Penilaian', roles: ['school_administrator', 'principal', 'vice_principal_curriculum', 'teacher', 'homeroom_teacher'] },
  { id: 'schedule', label: 'Jadwal', roles: ['school_administrator', 'principal', 'vice_principal_curriculum', 'teacher', 'homeroom_teacher', 'student'] },
  { id: 'admission', label: 'PPDB', roles: ['school_administrator', 'principal', 'school_tu'] },
  { id: 'portal', label: 'Portal', roles: ['student', 'parent_guardian'] },
  { id: 'reportCards', label: 'Rapor', roles: ['school_administrator', 'principal', 'vice_principal_curriculum', 'homeroom_teacher', 'student'] },
  { id: 'finance', label: 'Keuangan', roles: ['school_administrator', 'principal', 'school_treasurer'] },
  { id: 'hr', label: 'SDM & Payroll', roles: ['school_administrator', 'principal', 'school_tu', 'school_treasurer'] },
  { id: 'assets', label: 'Aset & Inventaris', roles: ['school_administrator', 'principal', 'school_tu', 'school_treasurer'] },
  { id: 'office', label: 'Tata Usaha & Arsip', roles: ['school_administrator', 'principal', 'school_tu'] },
  { id: 'library', label: 'Perpustakaan', roles: ['school_administrator', 'principal', 'school_tu'] },
  { id: 'privacy', label: 'Privasi & Keamanan', roles: ['school_administrator', 'principal'] },
  { id: 'integrations', label: 'Integrasi WhatsApp', roles: ['school_administrator', 'principal', 'school_tu'] },
  { id: 'dapodik', label: 'Dapodik', roles: ['school_administrator', 'principal', 'school_tu'] },
  { id: 'learning', label: 'Pembelajaran & Vokasi', roles: ['school_administrator', 'principal', 'vice_principal_curriculum', 'teacher', 'homeroom_teacher'] },
  { id: 'studentLearning', label: 'Tugas & Ujian', roles: ['student'] },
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
  const [mfaCode, setMfaCode] = useState('');
  const [claimToken, setClaimToken] = useState('');
  const [rows, setRows] = useState<Row[]>([]);
  const [resource, setResource] = useState<string>('academic-years');
  const [search, setSearch] = useState('');
  const [qrToken, setQrToken] = useState('');
  const [reportDateFrom, setReportDateFrom] = useState('');
  const [reportDateTo, setReportDateTo] = useState('');
  const [reportAsOf, setReportAsOf] = useState('');

  const isPlatformAdmin = user?.platform_roles?.some((role) => ['platform_super_admin', 'platform_admin'].includes(role)) ?? false;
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
      if (tab === 'accessControl') path = '/school/access-control/role-permissions';
      if (tab === 'academic') path = `/school/academic/${resource}`;
      if (tab === 'students') path = '/school/students';
      if (tab === 'staff') path = '/school/staff';
      if (tab === 'attendance') path = roles.includes('student') ? '/school/student-portal/attendance' : '/school/attendance/sessions';
      if (tab === 'assessment') path = roles.includes('student') ? '/school/student-portal/grades' : '/school/assessments';
      if (tab === 'schedule') path = roles.includes('student') ? '/school/student-portal/schedule' : '/school/schedule';
      if (tab === 'admission') path = '/school/admission/periods';
      if (tab === 'portal') path = roles.includes('parent_guardian') ? '/school/parent-portal/children' : '/school/student-portal/profile';
      if (tab === 'reportCards') path = roles.includes('student') ? '/school/student-portal/report-cards' : roles.includes('parent_guardian') ? '/school/parent-portal/children' : '/school/report-cards';
      if (tab === 'finance') path = '/school/finance/' + resource;
      if (tab === 'hr') path = '/school/hr/' + resource;
      if (tab === 'assets') path = resource === 'assets' ? '/school/assets' : resource === 'inventory-items' ? '/school/inventory/items' : '/school/inventory/procurement-requests';
      if (tab === 'office') path = resource === 'archive-documents' ? '/school/office/archive-documents' : '/school/office/correspondence';
      if (tab === 'library') path = resource === 'loans' ? '/school/library/loans' : '/school/library/books';
      if (tab === 'privacy') path = resource === 'incidents' ? '/school/privacy/security-incidents' : resource === 'requests' ? '/school/privacy/data-subject-requests' : '/school/privacy/consents';
      if (tab === 'integrations') path = '/school/integrations/whatsapp/outbox';
      if (tab === 'dapodik') path = '/school/dapodik/jobs';
      if (tab === 'studentLearning') path = resource === 'exams' ? '/school/student-portal/exams' : '/school/student-portal/assignments';
      if (tab === 'learning') {
        const paths: Record<string, string> = {
          assignments: '/school/learning/assignments', exams: '/school/learning/exams',
          'question-banks': '/school/learning/question-banks', pkl: '/school/pkl/placements',
          ukk: '/school/ukk-assessments', portfolio: '/school/portfolio/items',
          certifications: '/school/certifications',
        };
        path = paths[resource] ?? paths.assignments;
      }
      if (!path) { setRows([]); setBusy(false); return; }
      const params = new URLSearchParams();
      if (search) params.set('search', search);
      if (tab === 'finance' && resource.startsWith('reports/')) {
        if (resource === 'reports/balance-sheet') { if (reportAsOf) params.set('as_of', reportAsOf); }
        else { if (reportDateFrom) params.set('date_from', reportDateFrom); if (reportDateTo) params.set('date_to', reportDateTo); }
      }
      const query = params.toString();
      const result = await api<Page<Row> | { data: Row[]; totals?: Record<string, unknown>; note?: string; as_of?: string } | Row>(path + (query ? '?' + query : ''), { token, tenantSlug });
      if ('data' in result && Array.isArray(result.data)) {
        setRows(result.data);
        const report = result as { totals?: Record<string, unknown>; note?: string; as_of?: string };
        if (report.totals) setNotice(Object.entries(report.totals).map(([key, value]) => key + ': ' + String(value)).join(' · ') + (report.note ? ' · ' + report.note : '') + (report.as_of ? ' · Per tanggal ' + report.as_of : ''));
      } else setRows([result as Row]);
    } catch (error) {
      setNotice(errorMessage(error));
      setRows([]);
    } finally {
      setBusy(false);
    }
  }, [token, tenantSlug, tab, resource, search, roles, reportDateFrom, reportDateTo, reportAsOf]);

  useEffect(() => { void loadData(); }, [loadData]);

  useEffect(() => {
    const defaults: Partial<Record<Tab, string>> = {
      academic: 'academic-years', finance: 'accounts', hr: 'contracts', studentLearning: 'assignments',
      assets: 'assets', office: 'correspondence', library: 'books',
      privacy: 'consents', integrations: 'outbox', dapodik: 'jobs', learning: 'assignments',
    };
    if (defaults[tab]) setResource(defaults[tab]!);
  }, [tab]);

  async function login(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    setBusy(true);
    setNotice('');
    try {
      const result = await api<{ access_token: string; user: User }>('/auth/login', { method: 'POST', body: { identifier, password, device_name: 'SIASMK Web', ...(mfaCode ? { mfa_code: mfaCode } : {}) } });
      setToken(result.access_token);
      setUser(result.user);
      sessionStorage.setItem('siasmk_token', result.access_token);
      sessionStorage.setItem('siasmk_user', JSON.stringify(result.user));
      if (!result.user.platform_roles?.some((role) => ['platform_super_admin', 'platform_admin'].includes(role)) && result.user.memberships.length === 1) {
        const slug = result.user.memberships[0].slug;
        setTenantSlug(slug);
        sessionStorage.setItem('siasmk_tenant', slug);
      }
      setPassword(''); setMfaCode('');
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

  async function submitJson(path: string, body: Row, method: string = 'POST') {
    if (!token || !tenantSlug) return;
    setBusy(true); setNotice('');
    try {
      await api(path, { method, token, tenantSlug, body });
      setNotice('Data berhasil disimpan.');
      await loadData();
    } catch (error) { setNotice(errorMessage(error)); }
    finally { setBusy(false); }
  }

  async function submitFile(path: string, body: FormData) {
    if (!token || !tenantSlug) return;
    setBusy(true); setNotice('');
    try {
      await api(path, { method: 'POST', token, tenantSlug, body });
      setNotice('File berhasil diunggah dan tercatat.');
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
        <label>Kode MFA (jika diaktifkan)<input value={mfaCode} onChange={(e) => setMfaCode(e.target.value)} inputMode="numeric" autoComplete="one-time-code" maxLength={32} placeholder="6 digit / recovery code" /></label>
        <button disabled={busy}>{busy ? 'Memproses…' : 'Masuk'}</button>
      </form>
      <PasswordRecoveryPanel onNotice={setNotice} />
      {notice && <p className="notice error">{notice}</p>}
      <p className="footnote">API: {health === 'online' ? 'Terhubung' : health === 'checking' ? 'Memeriksa…' : 'Tidak tersedia'}</p>
      <details className="registration-details"><summary>Daftarkan sekolah baru</summary><SchoolRegistrationForm onNotice={setNotice} /></details>
    </section></main>;
  }

  if (!tenantSlug || !activeMembership) {
    if (isPlatformAdmin) return <PlatformConsole token={token} memberships={user.memberships} mfaEnabled={!!user.mfa_enabled} onMfaEnabledChange={(enabled) => { const updated = { ...user, mfa_enabled: enabled }; setUser(updated); sessionStorage.setItem('siasmk_user', JSON.stringify(updated)); }} onOpenSchool={chooseTenant} onLogout={logout} />;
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
      <header className="workspace-header"><div><p className="eyebrow">SISTEM INFORMASI AKADEMIK & MANAJEMEN SMK</p><h1>{navigation.find((item) => item.id === tab)?.label ?? 'Ringkasan'}</h1></div><div className="user-chip">{isPlatformAdmin && <button className="secondary-button" onClick={() => { setTenantSlug(''); sessionStorage.removeItem('siasmk_tenant'); }}>Platform</button>}<span className="avatar">{user.name.slice(0, 1).toUpperCase()}</span><span><strong>{user.name}</strong><small>{user.email}</small></span></div></header>
      {notice && <div className="notice">{notice}<button onClick={() => setNotice('')}>×</button></div>}

      {tab === 'accessControl' && <SchoolAccessControlPanel token={token} tenantSlug={tenantSlug} onNotice={setNotice} />}

      {tab === 'overview' && <><section className="welcome-card"><p className="eyebrow">SELAMAT DATANG</p><h2>{user.name}</h2><p>Anda sedang mengakses <strong>{activeMembership.school}</strong>. Data operasional sekolah dipisahkan pada database khusus sekolah ini.</p><div className="overview-stats"><div><small>Peran aktif</small><strong>{roles.map((role) => roleLabels[role] ?? role).join(', ')}</strong></div><div><small>Status API</small><strong>{health === 'online' ? 'Terhubung' : 'Memeriksa'}</strong></div><div><small>Isolasi data</small><strong>Database per sekolah</strong></div></div></section><AccountSecurityPanel token={token} enabled={!!user.mfa_enabled} onEnabledChange={(enabled) => { const updated = { ...user, mfa_enabled: enabled }; setUser(updated); sessionStorage.setItem('siasmk_user', JSON.stringify(updated)); }} onNotice={setNotice} /></>}

      {tab === 'academic' && <section className="data-panel"><div className="panel-toolbar"><select value={resource} onChange={(e) => setResource(e.target.value)}>{academicResources.map(([id, label]) => <option key={id} value={id}>{label}</option>)}</select><input placeholder="Cari data…" value={search} onChange={(e) => setSearch(e.target.value)} /><button className="secondary-button" onClick={() => void loadData()}>Muat ulang</button></div><DataTable rows={rows} busy={busy} />{roles.some((role) => ['school_administrator', 'principal', 'vice_principal_curriculum'].includes(role)) && <ResourceForm resource={resource} busy={busy} onSubmit={(body) => void submitJson(`/school/academic/${resource}`, body)} />}</section>}

      {tab === 'students' && <section className="data-panel"><div className="panel-toolbar"><input placeholder="Cari nama / NIS…" value={search} onChange={(e) => setSearch(e.target.value)} /><button className="secondary-button" onClick={() => void loadData()}>Muat ulang</button></div><DataTable rows={rows} busy={busy} /><SimpleForm title="Tambah siswa" fields={['student_number|Nomor induk siswa','national_student_number|NISN','full_name|Nama lengkap','gender|Jenis kelamin','birth_date|Tanggal lahir|date','phone|Telepon','email|Email','address|Alamat']} onSubmit={(body) => void submitJson('/school/students', body)} busy={busy} /></section>}

      {tab === 'staff' && <section className="data-panel"><div className="panel-toolbar"><input placeholder="Cari pegawai…" value={search} onChange={(e) => setSearch(e.target.value)} /><button className="secondary-button" onClick={() => void loadData()}>Muat ulang</button></div><DataTable rows={rows} busy={busy} /><SimpleForm title="Tambah guru / pegawai" fields={['employee_number|Nomor pegawai','full_name|Nama lengkap','staff_type|Jenis (teacher/administrative/support)','email|Email','phone|Telepon','joined_on|Tanggal bergabung|date']} onSubmit={(body) => void submitJson('/school/staff', body)} busy={busy} /></section>}

      {tab === 'attendance' && <section className="data-panel">{isStudent ? <DataTable rows={rows} busy={busy} /> : <><div className="panel-toolbar"><button className="secondary-button" onClick={() => void loadData()}>Muat ulang sesi</button></div><DataTable rows={rows} busy={busy} actions={(row) => <button className="small-button" onClick={() => void issueQr(Number(row.id))}>Buat QR</button>} /><SimpleForm title="Buat sesi presensi" fields={['academic_class_id|ID kelas|number','subject_id|ID mata pelajaran (opsional)|number','attendance_date|Tanggal|date','session_type|Jenis (daily/subject/practical/pkl)']} onSubmit={(body) => void submitJson('/school/attendance/sessions', body)} busy={busy} />{qrToken && <div className="token-panel"><small>Token QR (berlaku 60 detik)</small><code>{qrToken}</code></div>}</>}</section>}

      {tab === 'assessment' && <section className="data-panel"><div className="panel-toolbar"><button className="secondary-button" onClick={() => void loadData()}>Muat ulang</button></div><DataTable rows={rows} busy={busy} />{!isStudent && <SimpleForm title="Buat penilaian" fields={['academic_class_id|ID kelas|number','subject_id|ID mata pelajaran|number','semester_id|ID semester|number','title|Judul penilaian','assessment_type|Jenis (quiz/assignment/project/midterm/final/practical)','assessment_date|Tanggal|date','maximum_score|Nilai maksimum|number']} onSubmit={(body) => void submitJson('/school/assessments', body)} busy={busy} />}</section>}

      {tab === 'schedule' && <section className="data-panel"><div className="panel-toolbar"><button className="secondary-button" onClick={() => void loadData()}>Muat ulang</button></div><DataTable rows={rows} busy={busy} />{!isStudent && <SimpleForm title="Tambah jadwal (draft)" fields={['academic_year_id|ID tahun ajaran|number','academic_class_id|ID kelas|number','subject_id|ID mata pelajaran|number','teacher_staff_id|ID guru|number','room_id|ID ruang|number','day_of_week|Hari (1-7)|number','period_number|Jam ke-|number','starts_at|Mulai (HH:MM)','ends_at|Selesai (HH:MM)']} onSubmit={(body) => void submitJson('/school/schedule', body)} busy={busy} />}</section>}

      {tab === 'admission' && <section className="data-panel"><div className="panel-toolbar"><button className="secondary-button" onClick={() => void loadData()}>Muat ulang PPDB</button></div><DataTable rows={rows} busy={busy} /><SimpleForm title="Buat periode PPDB" fields={['name|Nama periode','academic_year_id|ID tahun ajaran|number','opens_on|Tanggal buka|date','closes_on|Tanggal tutup|date','selection_method|Metode (manual/score/quota/affirmation)']} onSubmit={(body) => void submitJson('/school/admission/periods', body)} busy={busy} /></section>}

      {tab === 'reportCards' && <section className="data-panel"><div className="panel-toolbar"><button className="secondary-button" onClick={() => void loadData()}>Muat ulang rapor</button></div><DataTable rows={rows} busy={busy} />{!isStudent && !isParent && <SimpleForm title="Generate rapor kelas" fields={['academic_class_id|ID kelas|number','semester_id|ID semester|number','homeroom_note|Catatan wali kelas']} onSubmit={(body) => void submitJson('/school/report-cards/generate', body)} busy={busy} />}</section>}

      {tab === 'finance' && <section className="data-panel"><div className="panel-toolbar"><select value={resource} onChange={(e) => setResource(e.target.value)}><option value="accounts">Chart of Accounts</option><option value="fiscal-periods">Periode Fiskal</option><option value="journal-entries">Jurnal</option><option value="invoices">Tagihan Siswa</option><option value="reports/trial-balance">Neraca Saldo</option><option value="reports/income-statement">Laba Rugi</option><option value="reports/balance-sheet">Neraca</option></select>{resource === 'reports/balance-sheet' ? <label>Per tanggal<input type="date" value={reportAsOf} onChange={(e) => setReportAsOf(e.target.value)} /></label> : resource.startsWith('reports/') ? <><label>Dari<input type="date" value={reportDateFrom} onChange={(e) => setReportDateFrom(e.target.value)} /></label><label>Sampai<input type="date" value={reportDateTo} onChange={(e) => setReportDateTo(e.target.value)} /></label></> : null}<button className="secondary-button" onClick={() => void loadData()}>Muat ulang</button></div><DataTable rows={rows} busy={busy} actions={(row) => resource === 'journal-entries' && row.status === 'draft' ? <button className="small-button" onClick={() => void submitJson('/school/finance/journal-entries/' + Number(row.id) + '/post', {})}>Posting jurnal</button> : null} />{resource === 'accounts' && <SimpleForm title="Tambah akun" fields={['code|Kode akun','name|Nama akun','account_type|Tipe (asset/liability/equity/revenue/expense)','normal_balance|Saldo normal (debit/credit)']} onSubmit={(body) => void submitJson('/school/finance/accounts', body)} busy={busy} />}{resource === 'fiscal-periods' && <SimpleForm title="Buat periode fiskal" fields={['name|Nama periode','starts_on|Mulai|date','ends_on|Selesai|date']} onSubmit={(body) => void submitJson('/school/finance/fiscal-periods', body)} busy={busy} />}{resource === 'journal-entries' && <><SimpleForm title="Buat jurnal draft" fields={['fiscal_period_id|ID periode fiskal|number','entry_number|Nomor jurnal','entry_date|Tanggal|date','description|Keterangan']} onSubmit={(body) => void submitJson('/school/finance/journal-entries', body)} busy={busy} /><SimpleForm title="Tambah baris jurnal" fields={['entry_id|ID jurnal draft|number','account_id|ID akun|number','debit|Debit|number','credit|Kredit|number','description|Keterangan']} onSubmit={(body) => { const id = Number(body.entry_id); delete body.entry_id; void submitJson('/school/finance/journal-entries/' + id + '/lines', body); }} busy={busy} /></>}{resource === 'invoices' && <><SimpleForm title="Buat tagihan siswa (satu baris)" fields={['student_id|ID siswa|number','academic_year_id|ID tahun ajaran|number','invoice_number|Nomor tagihan','issued_on|Tanggal terbit|date','due_on|Jatuh tempo|date','notes|Catatan','line_description|Deskripsi item','quantity|Jumlah|number','unit_price|Harga satuan|number']} onSubmit={(body) => { const lines = [{ description: String(body.line_description), quantity: Number(body.quantity), unit_price: Number(body.unit_price) }]; for (const key of ['line_description','quantity','unit_price']) delete body[key]; void submitJson('/school/finance/invoices', { ...body, lines }); }} busy={busy} /><SimpleForm title="Catat pembayaran manual" fields={['student_invoice_id|ID tagihan|number','provider_reference|Referensi pembayaran','idempotency_key|Kunci idempotensi unik','amount|Jumlah dibayar|number','payment_method|Metode pembayaran']} onSubmit={(body) => void submitJson('/school/finance/payments', body)} busy={busy} /></>}</section>}

      {tab === 'hr' && <section className="data-panel"><div className="panel-toolbar"><select value={resource} onChange={(e) => setResource(e.target.value)}><option value="contracts">Kontrak Pegawai</option><option value="leave-requests">Cuti/Izin</option><option value="payroll-periods">Periode Payroll</option><option value="payroll-runs">Payroll Runs</option></select><button className="secondary-button" onClick={() => void loadData()}>Muat ulang</button></div><DataTable rows={rows} busy={busy} />{resource === 'contracts' && <SimpleForm title="Tambah kontrak" fields={['staff_profile_id|ID pegawai|number','contract_type|Jenis (permanent/fixed_term/part_time/contractor)','starts_on|Mulai|date','ends_on|Selesai|date','base_salary|Gaji pokok|number']} onSubmit={(body) => void submitJson('/school/hr/contracts', body)} busy={busy} />}{resource === 'payroll-periods' && <SimpleForm title="Buat periode payroll" fields={['name|Nama periode','starts_on|Mulai|date','ends_on|Selesai|date','payment_date|Tanggal pembayaran|date']} onSubmit={(body) => void submitJson('/school/hr/payroll-periods', body)} busy={busy} />}</section>}

      {tab === 'assets' && <section className="data-panel"><div className="panel-toolbar"><select value={resource} onChange={(e) => setResource(e.target.value)}><option value="assets">Daftar Aset</option><option value="inventory-items">Item Inventaris</option><option value="procurement-requests">Permintaan Pengadaan</option></select><button className="secondary-button" onClick={() => void loadData()}>Muat ulang</button></div><DataTable rows={rows} busy={busy} />{resource === 'assets' && <SimpleForm title="Tambah aset" fields={['asset_tag|Kode aset','asset_category_id|ID kategori|number','name|Nama aset','serial_number|Nomor seri','purchased_on|Tanggal beli|date','purchase_cost|Harga perolehan|number']} onSubmit={(body) => void submitJson('/school/assets', body)} busy={busy} />}{resource === 'inventory-items' && <SimpleForm title="Tambah item inventaris" fields={['sku|SKU','name|Nama item','unit|Satuan','reorder_level|Batas minimum|number','average_unit_cost|Biaya rata-rata|number']} onSubmit={(body) => void submitJson('/school/inventory/items', body)} busy={busy} />}</section>}

      {tab === 'office' && <section className="data-panel"><div className="panel-toolbar"><select value={resource} onChange={(e) => setResource(e.target.value)}><option value="correspondence">Persuratan</option><option value="archive-documents">Arsip Dokumen</option></select><button className="secondary-button" onClick={() => void loadData()}>Muat ulang</button></div><DataTable rows={rows} busy={busy} />{resource === 'correspondence' && <SimpleForm title="Registrasi surat" fields={['direction|Arah (incoming/outgoing)','document_number|Nomor surat','document_date|Tanggal surat|date','subject|Perihal','sender|Pengirim','recipient|Penerima','classification|Klasifikasi (public/internal/confidential/restricted)']} onSubmit={(body) => void submitJson('/school/office/correspondence', body)} busy={busy} />}
        {resource === 'archive-documents' && <ArchiveUploadForm busy={busy} onSubmit={(form) => void submitFile('/school/office/archive-documents', form)} />}
      </section>}

      {tab === 'library' && <section className="data-panel"><div className="panel-toolbar"><select value={resource} onChange={(e) => setResource(e.target.value)}><option value="books">Katalog Buku</option><option value="loans">Peminjaman</option></select><button className="secondary-button" onClick={() => void loadData()}>Muat ulang</button></div><DataTable rows={rows} busy={busy} />{resource === 'books' && <SimpleForm title="Tambah buku" fields={['isbn|ISBN','title|Judul buku','authors|Penulis','publisher|Penerbit','publication_year|Tahun terbit|number','category|Kategori']} onSubmit={(body) => void submitJson('/school/library/books', body)} busy={busy} />}</section>}

      {tab === 'privacy' && <section className="data-panel"><div className="panel-toolbar"><select value={resource} onChange={(e) => setResource(e.target.value)}><option value="consents">Persetujuan</option><option value="requests">Permintaan Subjek Data</option><option value="incidents">Insiden Keamanan</option></select><button className="secondary-button" onClick={() => void loadData()}>Muat ulang</button></div><DataTable rows={rows} busy={busy} />{resource === 'consents' && <SimpleForm title="Catat persetujuan" fields={['subject_type|Subjek (student/guardian/staff)','subject_id|ID subjek|number','consent_type|Jenis persetujuan','purpose|Tujuan','evidence_reference|Referensi bukti']} onSubmit={(body) => void submitJson('/school/privacy/consents', body)} busy={busy} />}{resource === 'incidents' && <SimpleForm title="Catat insiden keamanan" fields={['incident_number|Nomor insiden','severity|Severity (low/medium/high/critical)','incident_type|Jenis insiden','summary|Ringkasan','detected_at|Waktu terdeteksi|datetime-local']} onSubmit={(body) => void submitJson('/school/privacy/security-incidents', body)} busy={busy} />}</section>}

      {tab === 'integrations' && <section className="data-panel"><div className="panel-toolbar"><button className="secondary-button" onClick={() => void loadData()}>Muat ulang outbox</button></div><DataTable rows={rows} busy={busy} /><SimpleForm title="Konfigurasi WhatsApp Cloud API" fields={['phone_number_id|Phone Number ID','access_token|Access Token','app_secret|Meta App Secret','verify_token|Webhook Verify Token','api_version|Graph API version (contoh v23.0)']} onSubmit={(body) => void submitJson('/school/integrations/whatsapp/config', body, 'PUT')} busy={busy} /><p className="muted">Setelah konfigurasi, verifikasi koneksi dan buat template yang sudah disetujui di Meta Business Manager. Pengiriman mensyaratkan persetujuan WhatsApp aktif.</p></section>}

      {tab === 'learning' && <section className="data-panel">
        <div className="panel-toolbar">
          <select value={resource} onChange={(e) => setResource(e.target.value)}>
            <option value="assignments">Tugas</option><option value="exams">Ujian</option>
            <option value="question-banks">Bank Soal</option><option value="pkl">Praktik Kerja Lapangan</option>
            <option value="ukk">UKK</option><option value="portfolio">Portofolio Siswa</option>
            <option value="certifications">Sertifikasi</option>
          </select>
          <button className="secondary-button" onClick={() => void loadData()}>Muat ulang</button>
        </div>
        <DataTable rows={rows} busy={busy} actions={(row) => <>
          {resource === 'assignments' && row.status === 'draft' && <button className="small-button" onClick={() => void submitJson('/school/learning/assignments/' + Number(row.id) + '/publish', {})}>Terbitkan</button>}
          {resource === 'exams' && row.status === 'draft' && <button className="small-button" onClick={() => void submitJson('/school/learning/exams/' + Number(row.id) + '/publish', {})}>Terbitkan</button>}
          {resource === 'portfolio' && row.review_status === 'pending' && <><button className="small-button" onClick={() => void submitJson('/school/portfolio/items/' + Number(row.id) + '/review', { decision: 'approved' })}>Setujui</button><button className="small-button" onClick={() => void submitJson('/school/portfolio/items/' + Number(row.id) + '/review', { decision: 'rejected' })}>Tolak</button></>}
        </>} />
        {resource === 'assignments' && <SimpleForm title="Buat tugas" fields={['academic_class_id|ID kelas|number','subject_id|ID mata pelajaran|number','semester_id|ID semester|number','title|Judul tugas','description|Deskripsi','assignment_type|Jenis (homework/project/practical/portfolio)','available_from|Mulai tersedia|datetime-local','due_at|Batas pengumpulan|datetime-local','maximum_score|Nilai maksimum|number']} onSubmit={(body) => void submitJson('/school/learning/assignments', body)} busy={busy} />}
        {resource === 'question-banks' && <SimpleForm title="Buat bank soal" fields={['subject_id|ID mata pelajaran|number','title|Nama bank soal']} onSubmit={(body) => void submitJson('/school/learning/question-banks', body)} busy={busy} />}
        {resource === 'exams' && <SimpleForm title="Buat ujian" fields={['academic_class_id|ID kelas|number','subject_id|ID mata pelajaran|number','semester_id|ID semester|number','title|Judul ujian','starts_at|Mulai|datetime-local','ends_at|Selesai|datetime-local','duration_minutes|Durasi menit|number','question_ids|ID soal (pisahkan koma)']} onSubmit={(body) => { const ids = String(body.question_ids ?? '').split(',').map((v) => Number(v.trim())).filter((v) => Number.isInteger(v) && v > 0); delete body.question_ids; void submitJson('/school/learning/exams', { ...body, question_ids: ids }); }} busy={busy} />}
        {resource === 'pkl' && <SimpleForm title="Penempatan PKL" fields={['student_id|ID siswa|number','company_name|Nama perusahaan','company_address|Alamat perusahaan','industry|Bidang industri','starts_on|Mulai|date','ends_on|Selesai|date','supervisor_name|Pembimbing industri','supervisor_phone|Telepon pembimbing']} onSubmit={(body) => void submitJson('/school/pkl/placements', body)} busy={busy} />}
        {resource === 'ukk' && <SimpleForm title="Catat asesmen UKK" fields={['student_id|ID siswa|number','study_program_id|ID program keahlian|number','assessment_name|Nama asesmen','scheme|Skema sertifikasi','assessed_on|Tanggal asesmen|date','score|Nilai|number','result|Hasil (pending/competent/not_competent)']} onSubmit={(body) => void submitJson('/school/ukk-assessments', body)} busy={busy} />}
        {resource === 'portfolio' && <SimpleForm title="Tambah portofolio siswa" fields={['student_id|ID siswa|number','title|Judul','description|Deskripsi','artifact_key|Kunci artefak','artifact_url|URL artefak']} onSubmit={(body) => void submitJson('/school/portfolio/items', body)} busy={busy} />}
        {resource === 'certifications' && <SimpleForm title="Catat sertifikasi" fields={['student_id|ID siswa|number','certification_name|Nama sertifikasi','issuing_body|Lembaga penerbit','certificate_number|Nomor sertifikat','issued_on|Tanggal terbit|date','expires_on|Tanggal kedaluwarsa|date','verification_url|URL verifikasi']} onSubmit={(body) => void submitJson('/school/certifications', body)} busy={busy} />}
      </section>}

      {tab === 'dapodik' && <section className="data-panel"><div className="panel-toolbar"><button className="secondary-button" onClick={() => void loadData()}>Muat ulang pekerjaan sinkronisasi</button></div><DataTable rows={rows} busy={busy} actions={(row) => <>{row.status === 'uploaded' && <button className="small-button" onClick={() => void submitJson(`/school/dapodik/jobs/${Number(row.id)}/validate`, {})}>Validasi</button>}{row.status === 'validated' && <button className="small-button" onClick={() => void submitJson(`/school/dapodik/jobs/${Number(row.id)}/apply`, {})}>Terapkan</button>}</>} /><DapodikUploadForm busy={busy} onSubmit={(form) => void submitFile('/school/dapodik/imports/students', form)} /><SimpleForm title="Tambah mapping kolom siswa" fields={['local_field|Field SIASMK (student_number/full_name/national_student_number/gender/birth_date)','dapodik_field|Nama kolom file Dapodik','owner_system|Pemilik data (dapodik/siasmk)']} onSubmit={(body) => void submitJson('/school/dapodik/mappings', body)} busy={busy} /><p className="muted">Adapter saat ini menggunakan CSV dengan mapping yang dikonfigurasi. Cocokkan format dengan file resmi Dapodik sekolah sebelum impor operasional.</p></section>}

      {tab === 'studentLearning' && <StudentLearningPanel token={token} tenantSlug={tenantSlug} resource={resource} rows={rows} busy={busy} onRefresh={() => void loadData()} onNotice={setNotice} onResourceChange={setResource} />}
      {tab === 'portal' && <section className="data-panel"><DataTable rows={rows} busy={busy} /><p className="muted">{isParent ? 'Data anak hanya ditampilkan jika hubungan wali diverifikasi dan akses portal diaktifkan sekolah.' : 'Portal siswa menampilkan data milik akun siswa yang telah diverifikasi.'}</p></section>}
      <footer className="app-footer"><span>SIASMK · Development build</span><span>Data sekolah terisolasi · Hak akses berbasis peran</span></footer>
    </main>
  </div>;
}



type StudentQuestion = { id: number; question_type: string; display_order: number; snapshot_prompt: string; snapshot_options: string | { option_key: string; option_text: string }[]; points: number };
type StudentAttempt = { id: number; expires_at: string; status: string };



type PlatformRegistration = { id: number; school_name: string; slug: string; contact_name: string; contact_email: string; contact_phone: string | null; notes: string | null; status: string; created_at: string };

function PlatformConsole({ token, memberships, mfaEnabled, onMfaEnabledChange, onOpenSchool, onLogout }: {
  token: string | null; memberships: Membership[]; mfaEnabled: boolean; onMfaEnabledChange: (enabled: boolean) => void;
  onOpenSchool: (slug: string) => void; onLogout: () => void;
}) {
  const [rows, setRows] = useState<PlatformRegistration[]>([]);
  const [filter, setFilter] = useState('pending');
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState('');

  const reload = useCallback(async () => {
    if (!token) return;
    setBusy(true);
    try {
      const result = await api<{ data: PlatformRegistration[] }>('/platform/tenant-registration-requests?status=' + filter, { token });
      setRows(result.data);
    } catch (error) { setNotice(errorMessage(error)); }
    finally { setBusy(false); }
  }, [token, filter]);

  useEffect(() => { void reload(); }, [reload]);

  async function review(id: number, decision: 'approve' | 'reject') {
    if (!token) return;
    const reason = decision === 'reject' ? window.prompt('Alasan penolakan:') : undefined;
    if (decision === 'reject' && !reason?.trim()) return;
    setBusy(true);
    try {
      await api('/platform/tenant-registration-requests/' + id + '/review', { method: 'POST', token, body: { decision, rejection_reason: reason } });
      setNotice('Permohonan berhasil diperbarui.');
      await reload();
    } catch (error) { setNotice(errorMessage(error)); }
    finally { setBusy(false); }
  }

  return <main className="auth-shell"><section className="auth-panel platform-panel">
    <div className="brand"><span className="brand-mark">S</span><span>SIASMK · PLATFORM</span></div>
    <h1>Administrasi platform</h1>
    <p className="muted">Tinjau permohonan sekolah. Persetujuan tidak langsung membuat database; provisioning tetap dijalankan dari operator CLI.</p>
    {memberships.map((membership) => <button className="school-choice" key={membership.slug} onClick={() => onOpenSchool(membership.slug)}><span><strong>{membership.school}</strong><small>{roleLabels[membership.role] ?? membership.role}</small></span><span>Buka sekolah →</span></button>)}
    <div className="panel-toolbar"><select value={filter} onChange={(e) => setFilter(e.target.value)}><option value="pending">Menunggu</option><option value="approved">Disetujui</option><option value="rejected">Ditolak</option><option value="provisioned">Sudah diprovisioning</option></select><button className="secondary-button" onClick={() => void reload()}>Muat ulang</button></div>
    {notice && <p className="notice">{notice}</p>}
    <div className="table-wrap"><table><thead><tr><th>Sekolah</th><th>Kontak</th><th>Status</th><th>Permohonan</th><th>Aksi</th></tr></thead><tbody>
      {rows.map((row) => <tr key={row.id}><td><strong>{row.school_name}</strong><small>{row.slug}</small></td><td>{row.contact_name}<small>{row.contact_email}</small><small>{row.contact_phone ?? ''}</small></td><td>{row.status}</td><td>{new Date(row.created_at).toLocaleString('id-ID')}<small>{row.notes ?? ''}</small></td><td>{row.status === 'pending' ? <><button className="small-button" disabled={busy} onClick={() => void review(row.id, 'approve')}>Setujui</button><button className="small-button" disabled={busy} onClick={() => void review(row.id, 'reject')}>Tolak</button></> : row.status === 'approved' ? <code>docker compose --profile tools run --rm provisioner php artisan siasmk:tenant-provision "{row.school_name}" {row.slug} --registration-request={row.id}</code> : row.status}</td></tr>)}
      {!rows.length && <tr><td colSpan={5}>{busy ? 'Memuat…' : 'Tidak ada permohonan pada status ini.'}</td></tr>}
    </tbody></table></div>
    {token && <AccountSecurityPanel token={token} enabled={mfaEnabled} onEnabledChange={onMfaEnabledChange} onNotice={setNotice} />}
    <button className="secondary-button" onClick={onLogout}>Keluar</button>
  </section></main>;
}

function SchoolRegistrationForm({ onNotice }: { onNotice: (message: string) => void }) {
  const [schoolName, setSchoolName] = useState('');
  const [slug, setSlug] = useState('');
  const [contactName, setContactName] = useState('');
  const [contactEmail, setContactEmail] = useState('');
  const [contactPhone, setContactPhone] = useState('');
  const [notes, setNotes] = useState('');
  const [busy, setBusy] = useState(false);

  async function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); setBusy(true); onNotice('');
    try {
      const result = await api<{ message: string; request_id: number }>('/public/school-registration-requests', {
        method: 'POST',
        body: { school_name: schoolName, slug: slug.toLowerCase().trim(), contact_name: contactName, contact_email: contactEmail, contact_phone: contactPhone || undefined, notes: notes || undefined },
      });
      onNotice(result.message + ' Nomor permohonan: ' + result.request_id + '.');
      setSchoolName(''); setSlug(''); setContactName(''); setContactEmail(''); setContactPhone(''); setNotes('');
    } catch (error) { onNotice(errorMessage(error)); }
    finally { setBusy(false); }
  }

  return <form className="form-stack registration-form" onSubmit={submit}>
    <p className="muted">Permohonan akan ditinjau administrator platform. Pengajuan belum otomatis membuat akun atau database sekolah.</p>
    <label>Nama sekolah<input value={schoolName} onChange={(e) => setSchoolName(e.target.value)} required maxLength={180} /></label>
    <label>Slug sekolah<input value={slug} onChange={(e) => setSlug(e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, '-'))} placeholder="smk-negeri-1" pattern="[a-z0-9]+(-[a-z0-9]+)*" required maxLength={80} /></label>
    <label>Nama penanggung jawab<input value={contactName} onChange={(e) => setContactName(e.target.value)} required maxLength={180} /></label>
    <label>Email kontak<input type="email" value={contactEmail} onChange={(e) => setContactEmail(e.target.value)} required maxLength={255} /></label>
    <label>Nomor telepon (opsional)<input value={contactPhone} onChange={(e) => setContactPhone(e.target.value)} maxLength={40} /></label>
    <label>Catatan (opsional)<textarea rows={3} value={notes} onChange={(e) => setNotes(e.target.value)} maxLength={3000} /></label>
    <button disabled={busy}>{busy ? 'Mengirim…' : 'Kirim permohonan'}</button>
  </form>;
}



function PasswordRecoveryPanel({ onNotice }: { onNotice: (message: string) => void }) {
  const [open, setOpen] = useState(false);
  const [email, setEmail] = useState('');
  const [token, setToken] = useState('');
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [stage, setStage] = useState<'request' | 'reset'>('request');
  const [busy, setBusy] = useState(false);

  async function requestReset(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); setBusy(true);
    try {
      const result = await api<{ message: string }>('/auth/password/forgot', { method: 'POST', body: { email } });
      onNotice(result.message + ' Jika email terdaftar, periksa kotak masuk dan folder spam.');
      setStage('reset');
    } catch (error) { onNotice(errorMessage(error)); }
    finally { setBusy(false); }
  }

  async function resetPassword(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); setBusy(true);
    try {
      const result = await api<{ message: string }>('/auth/password/reset', {
        method: 'POST',
        body: { email, token, password, password_confirmation: confirmation },
      });
      onNotice(result.message);
      setToken(''); setPassword(''); setConfirmation(''); setStage('request'); setOpen(false);
    } catch (error) { onNotice(errorMessage(error)); }
    finally { setBusy(false); }
  }

  return <div className="password-recovery">
    <button type="button" className="text-button" onClick={() => setOpen((value) => !value)}>Lupa password?</button>
    {open && <section className="inline-form">
      <h3>Pemulihan password</h3>
      {stage === 'request' ? <form className="form-stack" onSubmit={requestReset}>
        <p className="muted">Masukkan email akun. Jika terdaftar, kode pemulihan akan dikirim ke email tersebut.</p>
        <label>Email akun<input type="email" value={email} onChange={(e) => setEmail(e.target.value)} autoComplete="email" required /></label>
        <button disabled={busy}>{busy ? 'Mengirim…' : 'Kirim kode pemulihan'}</button>
      </form> : <form className="form-stack" onSubmit={resetPassword}>
        <label>Email akun<input type="email" value={email} onChange={(e) => setEmail(e.target.value)} required /></label>
        <label>Kode dari email<input value={token} onChange={(e) => setToken(e.target.value.trim())} minLength={64} maxLength={64} required /></label>
        <label>Password baru<input type="password" value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="new-password" minLength={12} required /></label>
        <label>Ulangi password baru<input type="password" value={confirmation} onChange={(e) => setConfirmation(e.target.value)} autoComplete="new-password" minLength={12} required /></label>
        <button disabled={busy}>{busy ? 'Memproses…' : 'Atur ulang password'}</button>
        <button type="button" className="secondary-button" onClick={() => setStage('request')}>Kirim kode baru</button>
      </form>}
    </section>}
  </div>;
}

function AccountSecurityPanel({ token, enabled, onEnabledChange, onNotice }: {
  token: string; enabled: boolean; onEnabledChange: (enabled: boolean) => void; onNotice: (message: string) => void;
}) {
  const [secret, setSecret] = useState('');
  const [otpUri, setOtpUri] = useState('');
  const [confirmCode, setConfirmCode] = useState('');
  const [recoveryCodes, setRecoveryCodes] = useState<string[]>([]);
  const [disableCode, setDisableCode] = useState('');
  const [currentPassword, setCurrentPassword] = useState('');
  const [busy, setBusy] = useState(false);

  async function startSetup() {
    setBusy(true);
    try {
      const result = await api<{ secret: string; otpauth_uri: string }>('/auth/mfa/setup', { method: 'POST', token, body: {} });
      setSecret(result.secret); setOtpUri(result.otpauth_uri);
      onNotice('Secret MFA dibuat. Tambahkan ke aplikasi authenticator lalu konfirmasi kode enam digit.');
    } catch (error) { onNotice(errorMessage(error)); }
    finally { setBusy(false); }
  }

  async function confirmSetup(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); setBusy(true);
    try {
      const result = await api<{ recovery_codes: string[] }>('/auth/mfa/confirm', { method: 'POST', token, body: { code: confirmCode } });
      setRecoveryCodes(result.recovery_codes); onEnabledChange(true); setSecret(''); setOtpUri(''); setConfirmCode('');
      onNotice('MFA aktif. Simpan recovery codes; kode hanya ditampilkan sekali.');
    } catch (error) { onNotice(errorMessage(error)); }
    finally { setBusy(false); }
  }

  async function disable(event: FormEvent<HTMLFormElement>) {
    event.preventDefault(); setBusy(true);
    try {
      await api('/auth/mfa/disable', { method: 'POST', token, body: { current_password: currentPassword, code: disableCode } });
      onEnabledChange(false); setCurrentPassword(''); setDisableCode(''); setRecoveryCodes([]);
      onNotice('MFA berhasil dinonaktifkan.');
    } catch (error) { onNotice(errorMessage(error)); }
    finally { setBusy(false); }
  }

  return <section className="data-panel">
    <div className="panel-toolbar"><div><p className="eyebrow">KEAMANAN AKUN</p><h2>Autentikasi dua faktor (MFA)</h2></div><strong>{enabled ? 'Aktif' : 'Belum aktif'}</strong></div>
    <p className="muted">MFA meminta kode authenticator saat login. Gunakan aplikasi TOTP seperti Google Authenticator, Microsoft Authenticator, atau 1Password.</p>
    {enabled ? <form className="inline-form" onSubmit={disable}>
      <h3>Nonaktifkan MFA</h3>
      <label>Password saat ini<input type="password" value={currentPassword} onChange={(e) => setCurrentPassword(e.target.value)} required /></label>
      <label>Kode authenticator / recovery<input value={disableCode} onChange={(e) => setDisableCode(e.target.value)} required maxLength={32} /></label>
      <button className="secondary-button" disabled={busy}>Nonaktifkan MFA</button>
    </form> : <>
      {!secret ? <button disabled={busy} onClick={() => void startSetup()}>Mulai konfigurasi MFA</button> : <form className="inline-form" onSubmit={confirmSetup}>
        <h3>Tambahkan akun ke aplikasi authenticator</h3>
        <p>Masukkan secret berikut secara manual pada aplikasi authenticator:</p>
        <code className="secret-code">{secret}</code>
        <details><summary>Tampilkan otpauth URI</summary><code className="secret-code">{otpUri}</code></details>
        <label>Kode enam digit<input value={confirmCode} onChange={(e) => setConfirmCode(e.target.value)} inputMode="numeric" autoComplete="one-time-code" pattern="[0-9]{6}" maxLength={6} required /></label>
        <button disabled={busy || confirmCode.length !== 6}>Verifikasi dan aktifkan MFA</button>
      </form>}
    </>}
    {recoveryCodes.length > 0 && <div className="notice"><strong>Recovery codes — simpan sekarang</strong><p>Setiap kode hanya dapat digunakan satu kali.</p><ul>{recoveryCodes.map((code) => <li key={code}><code>{code}</code></li>)}</ul><button className="secondary-button" onClick={() => setRecoveryCodes([])}>Saya sudah menyimpannya</button></div>}
  </section>;
}

function StudentLearningPanel({ token, tenantSlug, resource, rows, busy, onRefresh, onNotice, onResourceChange }: {
  token: string | null; tenantSlug: string; resource: string; rows: Row[]; busy: boolean;
  onRefresh: () => void; onNotice: (message: string) => void; onResourceChange: (value: string) => void;
}) {
  const [selectedAssignment, setSelectedAssignment] = useState<number | null>(null);
  const [submissionText, setSubmissionText] = useState('');
  const [attempt, setAttempt] = useState<StudentAttempt | null>(null);
  const [questions, setQuestions] = useState<StudentQuestion[]>([]);
  const [answers, setAnswers] = useState<Record<number, { selected_option?: string; answer_text?: string }>>({});
  const [actionBusy, setActionBusy] = useState(false);

  async function startExam(examId: number) {
    if (!token) return;
    setActionBusy(true); onNotice('');
    try {
      const result = await api<{ attempt: StudentAttempt; questions: StudentQuestion[] }>('/school/student-portal/exams/' + examId + '/start', { method: 'POST', token, tenantSlug, body: {} });
      setAttempt(result.attempt); setQuestions(result.questions); setAnswers({});
      onNotice('Ujian dimulai. Simpan setiap jawaban ke server sebelum mengirim ujian.');
    } catch (error) { onNotice(errorMessage(error)); }
    finally { setActionBusy(false); }
  }

  async function saveAnswer(question: StudentQuestion) {
    if (!token || !attempt) return;
    const answer = answers[question.id] ?? {};
    setActionBusy(true);
    try {
      await api('/school/student-portal/exam-attempts/' + attempt.id + '/answers', { method: 'POST', token, tenantSlug, body: { exam_session_question_id: question.id, ...answer } });
      onNotice('Jawaban nomor ' + question.display_order + ' tersimpan.');
    } catch (error) { onNotice(errorMessage(error)); }
    finally { setActionBusy(false); }
  }

  async function submitExam() {
    if (!token || !attempt) return;
    if (!window.confirm('Kirim jawaban ujian sekarang? Setelah dikirim, jawaban tidak dapat diubah.')) return;
    setActionBusy(true);
    try {
      await api('/school/student-portal/exam-attempts/' + attempt.id + '/submit', { method: 'POST', token, tenantSlug, body: {} });
      setAttempt(null); setQuestions([]); setAnswers({});
      onNotice('Ujian berhasil dikirim. Nilai essay menunggu pemeriksaan guru jika ada.');
      onRefresh();
    } catch (error) { onNotice(errorMessage(error)); }
    finally { setActionBusy(false); }
  }

  async function submitAssignment() {
    if (!token || !selectedAssignment || !submissionText.trim()) return;
    setActionBusy(true);
    try {
      await api('/school/student-portal/assignments/' + selectedAssignment + '/submit', { method: 'POST', token, tenantSlug, body: { submission_text: submissionText } });
      setSelectedAssignment(null); setSubmissionText('');
      onNotice('Tugas berhasil dikumpulkan.'); onRefresh();
    } catch (error) { onNotice(errorMessage(error)); }
    finally { setActionBusy(false); }
  }

  return <section className="data-panel">
    <div className="panel-toolbar"><select value={resource} onChange={(e) => onResourceChange(e.target.value)}><option value="assignments">Daftar tugas</option><option value="exams">Jadwal ujian</option></select><button className="secondary-button" onClick={onRefresh}>Muat ulang</button></div>
    {resource === 'assignments' && <>
      <div className="table-wrap"><table><thead><tr><th>Tugas</th><th>Batas waktu</th><th>Status</th><th>Nilai</th><th>Aksi</th></tr></thead><tbody>
        {rows.map((row) => <tr key={String(row.id)}><td>{String(row.title ?? '-')}</td><td>{String(row.due_at ?? '-')}</td><td>{String(row.submission_status ?? 'Belum dikumpulkan')}</td><td>{String(row.score ?? '-')}</td><td><button className="small-button" disabled={!!row.submission_status || busy} onClick={() => setSelectedAssignment(Number(row.id))}>Kumpulkan</button></td></tr>)}
        {!rows.length && <tr><td colSpan={5}>Belum ada tugas yang diterbitkan.</td></tr>}
      </tbody></table></div>
      {selectedAssignment && <form className="inline-form" onSubmit={(e) => { e.preventDefault(); void submitAssignment(); }}><h3>Pengumpulan tugas #{selectedAssignment}</h3><label>Jawaban / tautan portofolio<textarea rows={5} value={submissionText} onChange={(e) => setSubmissionText(e.target.value)} required /></label><button disabled={actionBusy || !submissionText.trim()}>Kirim tugas</button><button type="button" className="secondary-button" onClick={() => setSelectedAssignment(null)}>Batal</button></form>}
    </>}
    {resource === 'exams' && <>
      <div className="table-wrap"><table><thead><tr><th>Ujian</th><th>Mulai</th><th>Selesai</th><th>Status</th><th>Nilai objektif</th><th>Aksi</th></tr></thead><tbody>
        {rows.map((row) => <tr key={String(row.id)}><td>{String(row.title ?? '-')}</td><td>{String(row.starts_at ?? '-')}</td><td>{String(row.ends_at ?? '-')}</td><td>{String(row.attempt_status ?? 'Belum dimulai')}</td><td>{String(row.total_score ?? '-')}</td><td><button className="small-button" disabled={actionBusy || (!!row.attempt_status && row.attempt_status !== 'in_progress')} onClick={() => void startExam(Number(row.id))}>{row.attempt_status === 'in_progress' ? 'Lanjutkan' : 'Mulai'}</button></td></tr>)}
        {!rows.length && <tr><td colSpan={6}>Belum ada ujian yang diterbitkan.</td></tr>}
      </tbody></table></div>
      {attempt && <div className="inline-form"><h3>Ujian aktif · berakhir {new Date(attempt.expires_at).toLocaleString('id-ID')}</h3>
        {questions.map((question) => {
          const options = typeof question.snapshot_options === 'string' ? JSON.parse(question.snapshot_options) as { option_key: string; option_text: string }[] : question.snapshot_options;
          const answer = answers[question.id] ?? {};
          return <div className="question-card" key={question.id}><strong>{question.display_order}. {question.snapshot_prompt}</strong>
            {question.question_type === 'essay' ? <textarea rows={4} value={answer.answer_text ?? ''} onChange={(e) => setAnswers((old) => ({ ...old, [question.id]: { answer_text: e.target.value } }))} /> : <select value={answer.selected_option ?? ''} onChange={(e) => setAnswers((old) => ({ ...old, [question.id]: { selected_option: e.target.value } }))}><option value="">Pilih jawaban</option>{options.map((option) => <option key={option.option_key} value={option.option_key}>{option.option_key}. {option.option_text}</option>)}</select>}
            <button className="small-button" disabled={actionBusy} onClick={() => void saveAnswer(question)}>Simpan jawaban</button>
          </div>;
        })}
        <button disabled={actionBusy} onClick={() => void submitExam()}>Kirim seluruh ujian</button>
      </div>}
    </>}
  </section>;
}

function ArchiveUploadForm({ busy, onSubmit }: { busy: boolean; onSubmit: (form: FormData) => void }) {
  const [documentType, setDocumentType] = useState('general');
  const [title, setTitle] = useState('');
  const [classification, setClassification] = useState('internal');
  const [file, setFile] = useState<File | null>(null);
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!file) return;
    const form = new FormData();
    form.append('document_type', documentType);
    form.append('title', title);
    form.append('classification', classification);
    form.append('file', file);
    onSubmit(form);
  }
  return <form className="inline-form" onSubmit={submit}><h3>Unggah dokumen arsip (maks. 10 MB)</h3>
    <div className="form-grid">
      <label>Jenis dokumen<input value={documentType} onChange={(e) => setDocumentType(e.target.value)} required /></label>
      <label>Judul dokumen<input value={title} onChange={(e) => setTitle(e.target.value)} required /></label>
      <label>Klasifikasi<select value={classification} onChange={(e) => setClassification(e.target.value)}><option value="public">Public</option><option value="internal">Internal</option><option value="confidential">Confidential</option><option value="restricted">Restricted</option></select></label>
      <label>File<input type="file" accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg,.txt" onChange={(e) => setFile(e.target.files?.[0] ?? null)} required /></label>
    </div><button disabled={busy || !file}>Unggah</button>
  </form>;
}

function DapodikUploadForm({ busy, onSubmit }: { busy: boolean; onSubmit: (form: FormData) => void }) {
  const [jobNumber, setJobNumber] = useState('');
  const [file, setFile] = useState<File | null>(null);
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!file) return;
    const form = new FormData();
    form.append('job_number', jobNumber);
    form.append('file', file);
    onSubmit(form);
  }
  return <form className="inline-form" onSubmit={submit}><h3>Unggah CSV Dapodik untuk validasi</h3>
    <div className="form-grid">
      <label>Nomor pekerjaan<input value={jobNumber} onChange={(e) => setJobNumber(e.target.value)} required /></label>
      <label>File CSV<input type="file" accept=".csv,.txt" onChange={(e) => setFile(e.target.files?.[0] ?? null)} required /></label>
    </div><button disabled={busy || !file}>Unggah CSV</button>
  </form>;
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
      body[key] = ['academic_year_id','study_program_id','default_room_id','grade_level','capacity','default_weekly_hours','term_number','sort_order','day_of_week','period_number','subject_id','teacher_staff_id','room_id','staff_profile_id','asset_category_id','purchase_cost','publication_year','student_id','academic_class_id','semester_id','base_salary','quantity','unit_price','reorder_level','average_unit_cost','payroll_period_id','asset_id','copy_id','account_id','entry_id','period_id','maximum_score','duration_minutes','score','amount','retention_months','debit','credit','academic_year_id','payment_id'].includes(key) ? Number(value) : value;
    }
    onSubmit(body);
  }
  return <form className="inline-form" onSubmit={submit}><h3>{title}</h3><div className="form-grid">{fields.map((field) => { const [name, label, type] = field.split('|'); return <label key={name}>{label}<input type={type ?? 'text'} value={values[name] ?? ''} onChange={(e) => setValues((current) => ({ ...current, [name]: e.target.value }))} required={!['study_program_id','default_room_id','subject_id','teacher_staff_id','room_id','staff_profile_id','competency_group','curriculum_reference','phone','email','description','academic_year_id','homeroom_note','ends_on','purchased_on','isbn','sender','recipient','evidence_reference','ends_on','due_on','available_from','due_at','starts_at','ends_at','due_on','notes'].includes(name)} /></label>; })}</div><button disabled={busy}>Simpan</button></form>;
}

export default App;


type RolePermissionRow = {
  role_key: string;
  permission_key: string;
  default_granted: boolean;
  granted: boolean;
  overridden: boolean;
};

const permissionLabels: Record<string, string> = {
  'finance.reports.view': 'Melihat laporan keuangan',
  'finance.periods.close': 'Menutup periode fiskal',
  'finance.journals.post': 'Posting jurnal',
  'finance.payments.record': 'Mencatat pembayaran',
  'finance.refunds.approve': 'Menyetujui pengembalian dana',
  'dapodik.import.apply': 'Menerapkan impor Dapodik',
  'privacy.incidents.manage': 'Mengelola insiden privasi/keamanan',
  'hr.payroll.approve': 'Menyetujui payroll',
  'hr.payroll.mark_paid': 'Menandai payroll dibayar',
  'academics.report_cards.approve': 'Menyetujui rapor',
  'academics.report_cards.publish': 'Menerbitkan rapor',
  'academics.grades.lock': 'Mengunci nilai',
  'academics.grades.change_review': 'Meninjau perubahan nilai',
  'academics.curriculum.activate': 'Mengaktifkan kurikulum',
  'inventory.procurement.review': 'Meninjau pengadaan',
};

const permissionGroups: { key: string; label: string }[] = [
  { key: 'finance', label: 'Keuangan' },
  { key: 'academics', label: 'Akademik' },
  { key: 'hr', label: 'SDM & Payroll' },
  { key: 'inventory', label: 'Aset & Pengadaan' },
  { key: 'dapodik', label: 'Dapodik' },
  { key: 'privacy', label: 'Privasi & Keamanan' },
];

function SchoolAccessControlPanel({ token, tenantSlug, onNotice }: {
  token: string; tenantSlug: string; onNotice: (message: string) => void;
}) {
  const [matrix, setMatrix] = useState<RolePermissionRow[]>([]);
  const [busy, setBusy] = useState(false);
  const [saving, setSaving] = useState<string | null>(null);
  const [selectedRole, setSelectedRole] = useState('school_administrator');

  const reload = useCallback(async () => {
    setBusy(true);
    try {
      const result = await api<{ data: RolePermissionRow[] }>('/school/access-control/role-permissions', { token, tenantSlug });
      setMatrix(result.data);
    } catch (error) {
      onNotice(errorMessage(error));
      setMatrix([]);
    } finally {
      setBusy(false);
    }
  }, [token, tenantSlug, onNotice]);

  useEffect(() => { void reload(); }, [reload]);

  async function changePermission(row: RolePermissionRow, granted: boolean) {
    const key = row.role_key + '.' + row.permission_key;
    setSaving(key);
    onNotice('');
    try {
      await api('/school/access-control/role-permissions/' + encodeURIComponent(row.role_key) + '/' + encodeURIComponent(row.permission_key), {
        method: 'PUT', token, tenantSlug, body: { granted },
      });
      setMatrix((current) => current.map((item) => item.role_key === row.role_key && item.permission_key === row.permission_key
        ? { ...item, granted, overridden: true }
        : item));
      onNotice('Hak akses berhasil diperbarui untuk role ' + (roleLabels[row.role_key] ?? row.role_key) + '.');
    } catch (error) {
      onNotice(errorMessage(error));
    } finally {
      setSaving(null);
    }
  }

  const roleKeys = Array.from(new Set(matrix.map((row) => row.role_key)));
  const roleRows = matrix.filter((row) => row.role_key === selectedRole);
  const grouped = permissionGroups.map((group) => ({
    ...group,
    rows: roleRows.filter((row) => row.permission_key.startsWith(group.key + '.')),
  })).filter((group) => group.rows.length > 0);

  return <section className="data-panel access-control-panel">
    <div className="panel-toolbar access-toolbar">
      <div><h2>Matriks hak akses</h2><p className="muted">Atur izin khusus untuk setiap role pada sekolah aktif.</p></div>
      <button className="secondary-button" onClick={() => void reload()} disabled={busy}>Muat ulang</button>
    </div>
    <div className="access-warning"><strong>Perhatian:</strong> perubahan berlaku bagi seluruh anggota dengan role tersebut di sekolah ini. Hak akses dari beberapa role aktif bersifat gabungan; izin yang diberikan oleh role lain tetap berlaku.</div>
    <label className="role-picker">Role yang diatur
      <select value={selectedRole} onChange={(event) => setSelectedRole(event.target.value)}>
        {roleKeys.map((role) => <option key={role} value={role}>{roleLabels[role] ?? role}</option>)}
      </select>
    </label>
    {busy ? <div className="empty-state">Memuat matriks hak akses…</div> : grouped.length === 0 ? <div className="empty-state">Tidak ada permission yang terdaftar.</div> : grouped.map((group) => <section className="permission-group" key={group.key}>
      <h3>{group.label}</h3>
      <div className="permission-list">{group.rows.map((row) => {
        const key = row.role_key + '.' + row.permission_key;
        return <div className="permission-row" key={key}>
          <div className="permission-description">
            <strong>{permissionLabels[row.permission_key] ?? row.permission_key}</strong>
            <small>{row.permission_key}</small>
            <span className={row.overridden ? 'permission-state overridden' : 'permission-state'}>{row.overridden ? 'Override sekolah' : 'Default sistem'} · Default: {row.default_granted ? 'Diizinkan' : 'Ditolak'}</span>
          </div>
          <label className="permission-toggle">
            <input type="checkbox" checked={row.granted} disabled={saving !== null} onChange={(event) => void changePermission(row, event.target.checked)} />
            <span>{saving === key ? 'Menyimpan…' : row.granted ? 'Diizinkan' : 'Ditolak'}</span>
          </label>
        </div>;
      })}</div>
    </section>)}
    <p className="muted access-footnote">Role Administrator Sekolah memiliki izin bawaan penuh. Pengaturan ini hanya berlaku pada sekolah aktif.</p>
  </section>;
}
