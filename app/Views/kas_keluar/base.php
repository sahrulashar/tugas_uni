<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Dashboard Awal — FinanceOS Enterprise</title>

  <!-- Tailwind CSS -->
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            brand: {
              50:  '#eff6ff',
              100: '#dbeafe',
              500: '#3b82f6',
              600: '#2563eb',
              700: '#1d4ed8',
              800: '#1e40af',
              900: '#1e3a8a',
            },
            sidebar: '#0f172a',
          },
          fontFamily: {
            sans: ['Inter', 'system-ui', 'sans-serif'],
          },
        },
      },
    };
  </script>

  <!-- Google Fonts: Inter -->
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet" />

  <!-- React 18 CDN + Babel -->
  <script crossorigin src="https://unpkg.com/react@18/umd/react.development.js"></script>
  <script crossorigin src="https://unpkg.com/react-dom@18/umd/react-dom.development.js"></script>
  <script src="https://unpkg.com/@babel/standalone/babel.min.js"></script>

  <!-- Lucide Icons CDN -->
  <script src="https://unpkg.com/lucide@latest/dist/umd/lucide.js"></script>

  <style>
    * { box-sizing: border-box; }
    body { font-family: 'Inter', sans-serif; }
    ::-webkit-scrollbar { width: 5px; height: 5px; }
    ::-webkit-scrollbar-track { background: #0f172a; }
    ::-webkit-scrollbar-thumb { background: #334155; border-radius: 4px; }
    ::-webkit-scrollbar-thumb:hover { background: #475569; }
    .sidebar-transition { transition: all 0.25s cubic-bezier(0.4, 0, 0.2, 1); }
    @keyframes fadeIn { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }
    .fade-in { animation: fadeIn 0.3s ease-out forwards; }
  </style>
</head>
<body class="h-full bg-slate-100 text-slate-800 antialiased">

<!-- PHP → JS Data Bridge -->
<script>
  window.__DASHBOARD__   = <?= json_encode($dashboardData ?? []) ?>;
  window.__PERMISSIONS__ = <?= json_encode($permissions ?? []) ?>;
  window.__FLASH__ = {
    success: "<?= addslashes(session()->getFlashdata('success') ?? '') ?>",
    error:   "<?= addslashes(session()->getFlashdata('error')   ?? '') ?>"
  };
  window.__CSRF__ = {
    name:  "<?= csrf_token() ?>",
    value: "<?= csrf_hash() ?>"
  };
  <?php include APPPATH . "Views/_session_inject.php"; ?>
</script>

<div id="root"></div>

<script type="text/babel">
const { useState, useEffect, useRef } = React;

/* ─────────────────────────────────────────
   ICON HELPER (Lucide)
───────────────────────────────────────── */
function Icon({ name, size = 18, className = '' }) {
  const ref = useRef(null);
  useEffect(() => {
    if (ref.current && window.lucide) {
      ref.current.innerHTML = '';
      const iconDef = lucide[name] || lucide.HelpCircle;
      const svg = lucide.createElement(iconDef);
      svg.setAttribute('width', size);
      svg.setAttribute('height', size);
      ref.current.appendChild(svg);
    }
  }, [name, size]);
  return <span ref={ref} className={`inline-flex items-center justify-center ${className}`} />;
}

/* ─────────────────────────────────────────
   FORMAT HELPERS
───────────────────────────────────────── */
function formatRupiah(val) {
  const n = Number(val || 0);
  if (isNaN(n)) return 'Rp 0';
  return (n < 0 ? '-Rp ' : 'Rp ') + Math.abs(n).toLocaleString('id-ID');
}

function formatTanggal(tgl) {
  if (!tgl) return '-';
  const d = new Date(tgl.length === 10 ? tgl + 'T00:00:00' : tgl.replace(' ', 'T'));
  if (isNaN(d.getTime())) return tgl;
  return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
}

function formatWaktu(waktu) {
  if (!waktu) return '-';
  const d = new Date(waktu.replace(' ', 'T'));
  if (isNaN(d.getTime())) return waktu;
  return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short' }) + ' ' +
         d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
}

function getGreeting() {
  const h = new Date().getHours();
  if (h < 11) return 'Selamat pagi';
  if (h < 15) return 'Selamat siang';
  if (h < 18) return 'Selamat sore';
  return 'Selamat malam';
}

/* ─────────────────────────────────────────
   NAVIGATION DATA (Harmonized)
───────────────────────────────────────── */
const NAV = [
  { label: 'Dashboard Awal', icon: 'Home', href: '/46124026' },
  {
    label: 'Kas Keluar',
    icon: 'ArrowUpFromLine',
    children: [
      { label: 'Chart of Accounts', icon: 'BookOpen', href: '/46124026/kas_keluar/coa_l1H' },
      { label: 'Supplier',          icon: 'Truck',    href: '/46124026/kas_keluar/supplier_l1H' },
      { label: 'Karyawan',          icon: 'Users',    href: '/46124026/kas_keluar/karyawan_l1H' },
    ],
  },
  {
    label: 'Kas Masuk & Penjualan',
    icon: 'ArrowDownToLine',
    children: [
      { label: 'Kasir Penjualan (POS)', icon: 'ShoppingCart', href: '/46124026/penjualan/kasir_l1H' },
      { label: 'Master Barang & Stok',  icon: 'Package',      href: '/46124026/penjualan/barang_l1H' },
    ],
  },
  {
    label: 'Aktivitas Kas Keluar',
    icon: 'ClipboardList',
    children: [
      { label: 'Rencana Beli',      icon: 'ShoppingCart',   href: '/46124026/aktivitas/aktivitas1' },
      { label: 'Bukti Kas Keluar',  icon: 'Receipt',        href: '/46124026/aktivitas/aktivitas2' },
      { label: 'Rekap BKK',         icon: 'ClipboardCheck', href: '/46124026/aktivitas/aktivitas3' },
    ],
  },
  {
    label: 'Akuntansi & Analitik',
    icon: 'BarChart3',
    children: [
      { label: 'Executive Dashboard',     icon: 'PieChart',     href: '/46124026/dashboard' },
      { label: 'Praktikum Pertemuan 10',  icon: 'Sparkles',     href: '/46124026/dashboard/praktikum_l1H' },
      { label: 'Jurnal Umum (Automated)', icon: 'BookMarked',   href: '/46124026/akuntansi/jurnal_l1H' },
      { label: 'Neraca Saldo',            icon: 'Scale',        href: '/46124026/akuntansi/neraca_saldo_l1H' },
      { label: 'Praktikum Pertemuan 9',   icon: 'CheckCircle2', href: '/46124026/akuntansi/praktikum_l1H' },
    ],
  },
  {
    label: 'Pengaturan RBAC',
    icon: 'Shield',
    children: [
      { label: 'Manajemen User',  icon: 'Users',    href: '/46124026/rbac/user' },
      { label: 'Laman & Aksi',    icon: 'FileText', href: '/46124026/rbac/laman' },
      { label: 'Atur Hak Akses',  icon: 'Lock',     href: '/46124026/rbac/akses' },
    ],
  },
  { label: 'Audit Trail Log', icon: 'History', href: '/46124026/audit' },
];

/* ─────────────────────────────────────────
   SIDEBAR COMPONENTS
───────────────────────────────────────── */
function NavItem({ item, currentPath }) {
  const hasChildren = item.children && item.children.length > 0;
  const normalizedPath = currentPath.replace(/\/+$/, '') || '/';
  const isParentActive = hasChildren && item.children.some(c => c.href === normalizedPath);
  const [open, setOpen] = useState(isParentActive);

  if (!hasChildren) {
    const active = normalizedPath === item.href;
    return (
      <li>
        <a
          href={item.href}
          className={`flex items-center gap-3 px-3 py-2.5 rounded-lg text-sm font-medium transition-colors ${
            active
              ? 'bg-brand-600 text-white shadow-sm'
              : 'text-slate-400 hover:text-white hover:bg-slate-800/60'
          }`}
        >
          <Icon name={item.icon} size={18} />
          <span>{item.label}</span>
        </a>
      </li>
    );
  }

  return (
    <li>
      <button
        onClick={() => setOpen(!open)}
        className={`w-full flex items-center justify-between px-3 py-2.5 rounded-lg text-sm font-medium transition-colors ${
          isParentActive
            ? 'text-white bg-slate-800/80'
            : 'text-slate-400 hover:text-white hover:bg-slate-800/50'
        }`}
      >
        <div className="flex items-center gap-3">
          <Icon name={item.icon} size={18} />
          <span>{item.label}</span>
        </div>
        <Icon name={open ? 'ChevronDown' : 'ChevronRight'} size={14} className="text-slate-400" />
      </button>

      {open && (
        <ul className="mt-1 ml-4 pl-3 border-l border-slate-800 space-y-1 fade-in">
          {item.children.map(child => {
            const active = normalizedPath === child.href;
            return (
              <li key={child.label}>
                <a
                  href={child.href}
                  className={`flex items-center gap-2 px-3 py-2 rounded-lg text-xs font-medium transition-colors ${
                    active
                      ? 'bg-brand-600 text-white shadow-sm'
                      : 'text-slate-400 hover:text-white hover:bg-slate-800/60'
                  }`}
                >
                  <Icon name={child.icon} size={15} />
                  <span>{child.label}</span>
                </a>
              </li>
            );
          })}
        </ul>
      )}
    </li>
  );
}

function Sidebar({ collapsed, currentPath }) {
  const user = window._erpUser || { nama: 'User', kode: '', initial: 'U' };
  return (
    <aside
      className={`fixed inset-y-0 left-0 z-30 flex flex-col bg-sidebar sidebar-transition ${
        collapsed ? 'w-16' : 'w-64'
      }`}
    >
      {/* Brand */}
      <div className={`flex items-center gap-3 px-4 py-5 border-b border-slate-800 ${collapsed ? 'justify-center' : ''}`}>
        <div className="flex-shrink-0 w-8 h-8 rounded-lg bg-brand-600 flex items-center justify-center text-white shadow-md">
          <Icon name="Landmark" size={16} />
        </div>
        {!collapsed && (
          <div className="fade-in">
            <p className="text-white font-bold text-sm leading-tight">FinanceOS</p>
            <p className="text-slate-400 text-xs">Enterprise Suite</p>
          </div>
        )}
      </div>

      {/* Navigation */}
      <nav className="flex-1 overflow-y-auto px-3 py-4">
        {!collapsed && (
          <p className="text-[11px] font-semibold uppercase tracking-widest text-slate-500 px-3 mb-2">
            Menu Utama
          </p>
        )}
        <ul className="space-y-1">
          {NAV.map(item => (
            collapsed ? (
              <li key={item.label} title={item.label}>
                <a
                  href={item.href || (item.children?.[0]?.href ?? '#')}
                  className={`flex items-center justify-center w-full py-2.5 rounded-lg transition-colors ${
                    currentPath.replace(/\/+$/, '') === item.href
                      ? 'bg-brand-600 text-white'
                      : 'text-slate-400 hover:text-white hover:bg-slate-800/60'
                  }`}
                >
                  <Icon name={item.icon} size={18} />
                </a>
              </li>
            ) : (
              <NavItem key={item.label} item={item} currentPath={currentPath} />
            )
          ))}
        </ul>
      </nav>

      {/* Footer User */}
      <div className="p-3 border-t border-slate-800">
        {!collapsed && (
          <div className="flex items-center gap-2.5 px-2 pb-2.5 mb-2 border-b border-slate-800/80">
            <div className="w-8 h-8 rounded-full bg-brand-600 flex items-center justify-center text-white text-xs font-bold flex-shrink-0">
              {user.initial}
            </div>
            <div className="min-w-0">
              <p className="text-white text-xs font-semibold truncate">{user.nama}</p>
              <p className="text-slate-500 text-[11px] truncate">@{user.kode}</p>
            </div>
          </div>
        )}
        <a
          href="/logout"
          className={`flex items-center gap-3 px-3 py-2 text-sm text-slate-400 hover:text-red-400 hover:bg-red-500/10 rounded-lg transition-colors ${
            collapsed ? 'justify-center' : ''
          }`}
          title="Keluar"
        >
          <Icon name="LogOut" size={16} />
          {!collapsed && <span>Keluar</span>}
        </a>
      </div>
    </aside>
  );
}

/* ─────────────────────────────────────────
   KPI SUMMARY CARD
───────────────────────────────────────── */
function SummaryCard({ label, value, subtext, icon, color = 'blue', badge, badgeTone = 'slate' }) {
  const iconBgMap = {
    blue:    'bg-blue-500 text-white',
    emerald: 'bg-emerald-500 text-white',
    rose:    'bg-rose-500 text-white',
    amber:   'bg-amber-500 text-white',
    sky:     'bg-sky-500 text-white',
    purple:  'bg-purple-500 text-white',
  };
  const badgeMap = {
    slate:   'bg-slate-100 text-slate-600',
    emerald: 'bg-emerald-100 text-emerald-700',
    rose:    'bg-rose-100 text-rose-700',
    amber:   'bg-amber-100 text-amber-700',
    blue:    'bg-blue-100 text-blue-700',
  };

  return (
    <div className="bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm hover:shadow-md transition-shadow">
      <div className="flex items-start justify-between gap-3">
        <div className="min-w-0">
          <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-400">{label}</p>
          <h3 className="text-xl font-extrabold text-slate-900 mt-1 truncate" title={value}>{value}</h3>
        </div>
        <div className={`w-10 h-10 rounded-xl flex items-center justify-center shadow-sm flex-shrink-0 ${iconBgMap[color] || iconBgMap.blue}`}>
          <Icon name={icon} size={18} />
        </div>
      </div>
      <div className="mt-3 pt-3 border-t border-slate-100 flex items-center justify-between gap-2 text-xs">
        <span className="text-slate-500 truncate">{subtext}</span>
        {badge && (
          <span className={`font-semibold px-2 py-0.5 rounded-full text-[11px] flex-shrink-0 ${badgeMap[badgeTone] || badgeMap.slate}`}>
            {badge}
          </span>
        )}
      </div>
    </div>
  );
}

/* ─────────────────────────────────────────
   QUICK LAUNCH MODULE CARD
───────────────────────────────────────── */
function ModuleCard({ title, desc, icon, href, count, countLabel, color = 'blue', allowed = true }) {
  const colorMap = {
    blue:    'bg-blue-50 text-blue-600 border-blue-100',
    emerald: 'bg-emerald-50 text-emerald-600 border-emerald-100',
    rose:    'bg-rose-50 text-rose-600 border-rose-100',
    amber:   'bg-amber-50 text-amber-600 border-amber-100',
    purple:  'bg-purple-50 text-purple-600 border-purple-100',
    indigo:  'bg-indigo-50 text-indigo-600 border-indigo-100',
    sky:     'bg-sky-50 text-sky-600 border-sky-100',
    slate:   'bg-slate-100 text-slate-600 border-slate-200',
  };

  const inner = (
    <div className={`h-full rounded-xl border p-4 transition-all ${
      allowed
        ? 'bg-white border-slate-200/80 hover:border-brand-400 hover:shadow-md cursor-pointer group'
        : 'bg-slate-50/80 border-slate-200/60 opacity-65 cursor-not-allowed'
    }`}>
      <div className="flex items-start justify-between gap-2">
        <div className={`w-9 h-9 rounded-lg border flex items-center justify-center ${colorMap[color] || colorMap.blue}`}>
          <Icon name={icon} size={17} />
        </div>
        {allowed ? (
          count !== undefined && count !== null ? (
            <span className="text-[11px] font-bold px-2 py-0.5 rounded-full bg-slate-100 text-slate-600">
              {count} {countLabel || ''}
            </span>
          ) : (
            <Icon name="ArrowUpRight" size={15} className="text-slate-300 group-hover:text-brand-600 transition-colors" />
          )
        ) : (
          <span className="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-slate-200 text-slate-500 flex items-center gap-1">
            <Icon name="Lock" size={10} /> Terbatas
          </span>
        )}
      </div>
      <h4 className={`text-sm font-bold mt-3 ${allowed ? 'text-slate-800 group-hover:text-brand-700' : 'text-slate-500'}`}>
        {title}
      </h4>
      <p className="text-xs text-slate-500 mt-0.5 leading-relaxed">{desc}</p>
    </div>
  );

  return allowed ? <a href={href} className="block h-full">{inner}</a> : <div className="h-full">{inner}</div>;
}

/* ─────────────────────────────────────────
   DASHBOARD AWAL MAIN APP
───────────────────────────────────────── */
function DashboardAwalApp() {
  const [collapsed, setCollapsed] = useState(false);
  const [activeTab, setActiveTab] = useState('bkk');
  const [flash, setFlash] = useState(window.__FLASH__ || { success: '', error: '' });

  const data        = window.__DASHBOARD__   || {};
  const perms       = window.__PERMISSIONS__ || {};
  const user        = window._erpUser        || { nama: 'User', kode: '', initial: 'U' };
  const periode     = data.periode           || {};
  const summary     = data.summary           || {};
  const counts      = data.master_counts     || {};
  const neraca      = data.neraca            || {};
  const kasAccounts = data.kas_accounts      || [];
  const lowStock    = data.low_stock         || [];
  const recentBkk   = data.recent_bkk        || [];
  const recentSales = data.recent_sales      || [];
  const recentAudit = data.recent_audits     || [];

  const todayLabel = new Date().toLocaleDateString('id-ID', {
    weekday: 'long', day: '2-digit', month: 'long', year: 'numeric',
  });

  const can = (kode) => Boolean(perms[kode]);

  const quickModules = [
    {
      title: 'Executive Dashboard',
      desc: 'Grafik analitik arus kas, COA, Pareto produk, supplier & interpretasinya.',
      icon: 'PieChart',
      href: '/46124026/dashboard',
      color: 'purple',
      allowed: can('dsh'),
    },
    {
      title: 'Kasir Penjualan (POS)',
      desc: 'Transaksi penjualan kasir dengan potong stok & jurnal otomatis.',
      icon: 'ShoppingCart',
      href: '/46124026/penjualan/kasir_l1H',
      count: summary.transaksi_penjualan_tahun_ini || 0,
      countLabel: 'faktur',
      color: 'emerald',
      allowed: can('pos'),
    },
    {
      title: 'Bukti Kas Keluar (BKK)',
      desc: 'Pencatatan pembayaran kas keluar terintegrasi saldo kas & jurnal.',
      icon: 'Receipt',
      href: '/46124026/aktivitas/aktivitas2',
      count: counts.bkk || 0,
      countLabel: 'dok',
      color: 'rose',
      allowed: can('ak2'),
    },
    {
      title: 'Rencana Beli',
      desc: 'Pengajuan rencana pembelian ke supplier (Aktivitas 1).',
      icon: 'ClipboardList',
      href: '/46124026/aktivitas/aktivitas1',
      count: counts.rbeli || 0,
      countLabel: 'dok',
      color: 'amber',
      allowed: can('ak1'),
    },
    {
      title: 'Rekap BKK',
      desc: 'Rekapitulasi berkala dokumen bukti kas keluar (Aktivitas 3).',
      icon: 'ClipboardCheck',
      href: '/46124026/aktivitas/aktivitas3',
      count: counts.rekap || 0,
      countLabel: 'rekap',
      color: 'sky',
      allowed: can('ak3'),
    },
    {
      title: 'Chart of Accounts',
      desc: 'Kelola daftar akun akuntansi, saldo awal, dan klasifikasi COA.',
      icon: 'BookOpen',
      href: '/46124026/kas_keluar/coa_l1H',
      count: counts.coa || 0,
      countLabel: 'akun',
      color: 'blue',
      allowed: can('coa'),
    },
    {
      title: 'Master Barang & Stok',
      desc: 'Kelola katalog produk, HPP, harga jual, dan persediaan gudang.',
      icon: 'Package',
      href: '/46124026/penjualan/barang_l1H',
      count: counts.barang || 0,
      countLabel: 'item',
      color: 'indigo',
      allowed: can('brg'),
    },
    {
      title: 'Jurnal Umum & Neraca',
      desc: 'Pantau pembukuan otomatis double-entry & keseimbangan neraca saldo.',
      icon: 'Scale',
      href: '/46124026/akuntansi/neraca_saldo_l1H',
      count: counts.jurnal || 0,
      countLabel: 'jurnal',
      color: 'slate',
      allowed: can('nrc') || can('jrn'),
    },
  ];

  const aksiBadgeColor = (aksi) => {
    const a = String(aksi || '').toUpperCase();
    if (a === 'TAMBAH') return 'bg-emerald-100 text-emerald-700';
    if (a === 'EDIT' || a === 'UPDATE') return 'bg-blue-100 text-blue-700';
    if (a === 'HAPUS' || a === 'SOFT_DELETE' || a === 'NONAKTIF') return 'bg-rose-100 text-rose-700';
    if (a === 'LOGIN' || a === 'LOGOUT') return 'bg-purple-100 text-purple-700';
    return 'bg-slate-100 text-slate-600';
  };

  return (
    <div className="flex h-screen overflow-hidden">
      <Sidebar collapsed={collapsed} currentPath="/46124026" />

      <div className={`flex-1 flex flex-col min-w-0 overflow-hidden sidebar-transition ${collapsed ? 'ml-16' : 'ml-64'}`}>
        {/* Topbar */}
        <header className="h-16 bg-white border-b border-slate-200 px-6 flex items-center justify-between flex-shrink-0 z-20 shadow-sm">
          <div className="flex items-center gap-3">
            <button
              onClick={() => setCollapsed(!collapsed)}
              className="p-2 text-slate-500 hover:text-slate-800 rounded-lg hover:bg-slate-100 transition-colors"
              title="Toggle Sidebar"
            >
              <Icon name="Menu" size={18} />
            </button>
            <div className="flex items-center gap-2 text-sm text-slate-500">
              <span className="text-slate-800 font-bold">Dashboard Awal</span>
              <span className="hidden sm:inline text-slate-300">•</span>
              <span className="hidden sm:inline text-xs text-slate-500">{todayLabel}</span>
            </div>
          </div>

          <div className="flex items-center gap-2.5">
            {can('dsh') && (
              <a
                href="/46124026/dashboard"
                className="px-3.5 py-2 bg-brand-600 hover:bg-brand-700 text-white rounded-xl text-xs font-semibold flex items-center gap-1.5 transition-all shadow-sm"
              >
                <Icon name="PieChart" size={14} /> Executive Dashboard
              </a>
            )}
            <a
              href="/46124026/audit"
              className="hidden sm:flex px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-medium items-center gap-1.5 transition-colors"
            >
              <Icon name="History" size={14} /> Audit Trail
            </a>
            <div className="w-8 h-8 rounded-full bg-brand-600 text-white font-bold flex items-center justify-center text-xs shadow" title={user.nama}>
              {user.initial}
            </div>
          </div>
        </header>

        {/* Main Content */}
        <main className="flex-1 overflow-y-auto p-6 space-y-6">

          {/* Flash Messages */}
          {(flash.success || flash.error) && (
            <div className={`fade-in flex items-center justify-between gap-3 px-4 py-3 rounded-xl border text-xs font-medium shadow-sm ${
              flash.error
                ? 'bg-rose-50 border-rose-200 text-rose-700'
                : 'bg-emerald-50 border-emerald-200 text-emerald-700'
            }`}>
              <div className="flex items-center gap-2">
                <Icon name={flash.error ? 'AlertCircle' : 'CheckCircle2'} size={16} />
                <span>{flash.error || flash.success}</span>
              </div>
              <button
                onClick={() => setFlash({ success: '', error: '' })}
                className="p-1 rounded hover:bg-black/5"
              >
                <Icon name="X" size={14} />
              </button>
            </div>
          )}

          {/* Hero Welcome Banner */}
          <div className="fade-in relative overflow-hidden rounded-2xl bg-gradient-to-r from-slate-900 via-brand-900 to-brand-700 text-white p-6 shadow-md">
            <div className="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-5">
              <div>
                <div className="inline-flex items-center gap-2 px-2.5 py-1 rounded-full bg-white/10 border border-white/15 text-[11px] font-semibold text-blue-100">
                  <Icon name="Sparkles" size={12} />
                  FinanceOS Enterprise ERP • Periode {periode.label_bulan || '-'}
                </div>
                <h1 className="text-2xl font-extrabold mt-2.5 tracking-tight">
                  {getGreeting()}, {user.nama}!
                </h1>
                <p className="text-xs sm:text-sm text-blue-100/90 mt-1 max-w-2xl leading-relaxed">
                  Pantau ringkasan operasional harian, status likuiditas kas, stok persediaan, dan transaksi terbaru secara real-time.
                  Untuk analisis grafik mendalam beserta interpretasinya, buka menu <strong>Executive Dashboard</strong>.
                </p>
              </div>

              <div className="flex flex-wrap items-center gap-2.5 flex-shrink-0">
                {can('dsh') && (
                  <a
                    href="/46124026/dashboard"
                    className="px-4 py-2.5 bg-white text-brand-800 hover:bg-blue-50 rounded-xl text-xs font-bold flex items-center gap-2 shadow-sm transition-colors"
                  >
                    <Icon name="BarChart3" size={15} /> Lihat Grafik &amp; Interpretasi
                  </a>
                )}
                {can('pos') && (
                  <a
                    href="/46124026/penjualan/kasir_l1H"
                    className="px-3.5 py-2.5 bg-emerald-500/90 hover:bg-emerald-500 text-white rounded-xl text-xs font-semibold flex items-center gap-1.5 transition-colors"
                  >
                    <Icon name="ShoppingCart" size={14} /> Kasir POS
                  </a>
                )}
                {can('ak2') && (
                  <a
                    href="/46124026/aktivitas/aktivitas2/tambah_l1H"
                    className="px-3.5 py-2.5 bg-white/15 hover:bg-white/25 border border-white/20 text-white rounded-xl text-xs font-semibold flex items-center gap-1.5 transition-colors"
                  >
                    <Icon name="PlusCircle" size={14} /> Buat BKK
                  </a>
                )}
                {can('ak1') && (
                  <a
                    href="/46124026/aktivitas/aktivitas1/tambah_l1H"
                    className="px-3.5 py-2.5 bg-white/15 hover:bg-white/25 border border-white/20 text-white rounded-xl text-xs font-semibold flex items-center gap-1.5 transition-colors"
                  >
                    <Icon name="FilePlus" size={14} /> Rencana Beli
                  </a>
                )}
              </div>
            </div>
          </div>

          {/* Row 1: 4 Operational Real-Time KPI Cards */}
          <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <SummaryCard
              label="Total Saldo Kas & Bank"
              value={formatRupiah(summary.total_saldo_kas)}
              subtext={`${summary.jumlah_akun_kas || 0} akun aktif (${summary.akun_siap || 0} siap pakai)`}
              icon="Landmark"
              color="sky"
              badge={(summary.akun_perlu_topup || 0) > 0 ? `${summary.akun_perlu_topup} Perlu Top-Up` : 'Likuiditas Sehat'}
              badgeTone={(summary.akun_perlu_topup || 0) > 0 ? 'rose' : 'emerald'}
            />
            <SummaryCard
              label={`Penjualan (${periode.label_bulan || 'Bulan Ini'})`}
              value={formatRupiah(summary.penjualan_bulan_ini)}
              subtext={`Tahun ${periode.year || ''}: ${formatRupiah(summary.penjualan_tahun_ini)}`}
              icon="ArrowDownToLine"
              color="emerald"
              badge={`${summary.transaksi_penjualan_bulan_ini || 0} Faktur`}
              badgeTone="emerald"
            />
            <SummaryCard
              label={`Kas Keluar BKK (${periode.label_bulan || 'Bulan Ini'})`}
              value={formatRupiah(summary.bkk_bulan_ini)}
              subtext={`Tahun ${periode.year || ''}: ${formatRupiah(summary.bkk_tahun_ini)}`}
              icon="ArrowUpFromLine"
              color="rose"
              badge={`${summary.transaksi_bkk_bulan_ini || 0} Dokumen`}
              badgeTone="rose"
            />
            <SummaryCard
              label="Arus Kas Bersih (Bulan Ini)"
              value={formatRupiah(summary.net_bulan_ini)}
              subtext={`Net Tahunan: ${formatRupiah(summary.net_tahun_ini)}`}
              icon="Wallet"
              color={(summary.net_bulan_ini || 0) >= 0 ? 'blue' : 'rose'}
              badge={(summary.net_bulan_ini || 0) >= 0 ? 'Surplus' : 'Defisit'}
              badgeTone={(summary.net_bulan_ini || 0) >= 0 ? 'blue' : 'rose'}
            />
          </div>

          {/* Row 2: Akses Cepat Modul ERP */}
          <section className="space-y-3">
            <div className="flex items-center justify-between">
              <div>
                <h2 className="text-sm font-bold text-slate-800">Akses Cepat Modul ERP</h2>
                <p className="text-xs text-slate-500">Navigasi cepat ke modul operasional &amp; analitik sesuai hak akses RBAC Anda.</p>
              </div>
              <div className="hidden md:flex items-center gap-3 text-xs text-slate-500">
                <span>Supplier: <strong className="text-slate-700">{counts.supplier || 0}</strong></span>
                <span>•</span>
                <span>Karyawan: <strong className="text-slate-700">{counts.karyawan || 0}</strong></span>
                <span>•</span>
                <span>COA: <strong className="text-slate-700">{counts.coa || 0}</strong></span>
              </div>
            </div>
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
              {quickModules.map((m) => (
                <ModuleCard key={m.title} {...m} />
              ))}
            </div>
          </section>

          {/* Row 3: Status Sistem (Likuiditas & Neraca vs Pantauan Stok) */}
          <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
            {/* Kiri: Status Neraca Saldo + Posisi Akun Kas */}
            <div className="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-5 flex flex-col gap-4">
              <div className="flex items-center justify-between">
                <div>
                  <h3 className="text-sm font-bold text-slate-800">Kesehatan Kas &amp; Neraca Saldo</h3>
                  <p className="text-xs text-slate-400 mt-0.5">Rekonsiliasi jurnal otomatis &amp; saldo akun sumber dana BKK</p>
                </div>
                {can('nrc') && (
                  <a href="/46124026/akuntansi/neraca_saldo_l1H" className="text-xs font-semibold text-brand-600 hover:underline flex items-center gap-1">
                    Detail Neraca <Icon name="ArrowRight" size={13} />
                  </a>
                )}
              </div>

              {/* Banner Status Neraca */}
              <div className={`rounded-xl p-3.5 border flex items-center justify-between gap-3 ${
                neraca.is_balance
                  ? 'bg-emerald-50/70 border-emerald-200 text-emerald-800'
                  : 'bg-rose-50/70 border-rose-200 text-rose-800'
              }`}>
                <div className="flex items-center gap-2.5">
                  <Icon name={neraca.is_balance ? 'CheckCircle2' : 'AlertTriangle'} size={18} />
                  <div>
                    <p className="text-xs font-bold">
                      Neraca Saldo: {neraca.is_balance ? '100% Seimbang (Balanced)' : `Selisih ${formatRupiah(neraca.selisih)}`}
                    </p>
                    <p className="text-[11px] opacity-80">
                      Debit {formatRupiah(neraca.tot_akhir_debit)} · Kredit {formatRupiah(neraca.tot_akhir_kredit)} ({neraca.jumlah_akun || 0} akun)
                    </p>
                  </div>
                </div>
                <span className={`text-[10px] font-bold px-2 py-0.5 rounded-full ${
                  neraca.is_balance ? 'bg-emerald-600 text-white' : 'bg-rose-600 text-white'
                }`}>
                  {neraca.is_balance ? 'OK' : 'CEK'}
                </span>
              </div>

              {/* Daftar Akun Kas & Bank */}
              <div className="space-y-2">
                <p className="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Saldo Akun Kas &amp; Bank</p>
                {kasAccounts.length > 0 ? (
                  <div className="divide-y divide-slate-100 border border-slate-100 rounded-xl overflow-hidden">
                    {kasAccounts.slice(0, 5).map((acc) => {
                      const siap = Number(acc.saldo_akhir) > 0;
                      return (
                        <div key={acc.kode_coa} className="flex items-center justify-between px-3.5 py-2.5 text-xs hover:bg-slate-50">
                          <div className="min-w-0 pr-3">
                            <span className="font-mono font-bold text-slate-700">{acc.kode_coa}</span>
                            <span className="text-slate-600 ml-2">{acc.nama_coa}</span>
                          </div>
                          <div className="flex items-center gap-2.5 flex-shrink-0">
                            <span className={`font-mono font-bold ${siap ? 'text-slate-800' : 'text-rose-600'}`}>
                              {formatRupiah(acc.saldo_akhir)}
                            </span>
                            <span className={`text-[10px] font-semibold px-2 py-0.5 rounded-full ${
                              siap ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'
                            }`}>
                              {siap ? 'Siap' : 'Top-Up'}
                            </span>
                          </div>
                        </div>
                      );
                    })}
                  </div>
                ) : (
                  <p className="text-xs text-slate-400 italic py-3">Belum ada akun kas/bank aktif.</p>
                )}
              </div>
            </div>

            {/* Kanan: Pantauan Stok Barang */}
            <div className="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-5 flex flex-col gap-4">
              <div className="flex items-center justify-between">
                <div>
                  <h3 className="text-sm font-bold text-slate-800">Pantauan Stok Barang Gudang</h3>
                  <p className="text-xs text-slate-400 mt-0.5">5 produk dengan stok terendah (ambang perhatian &le; 10 unit)</p>
                </div>
                {can('brg') && (
                  <a href="/46124026/penjualan/barang_l1H" className="text-xs font-semibold text-brand-600 hover:underline flex items-center gap-1">
                    Kelola Stok <Icon name="ArrowRight" size={13} />
                  </a>
                )}
              </div>

              {lowStock.length > 0 ? (
                <div className="divide-y divide-slate-100 border border-slate-100 rounded-xl overflow-hidden">
                  {lowStock.map((item) => {
                    const stok = Number(item.stok || 0);
                    const statusCls = stok <= 0
                      ? 'bg-rose-100 text-rose-700'
                      : stok <= 10
                        ? 'bg-amber-100 text-amber-700'
                        : 'bg-emerald-100 text-emerald-700';
                    const statusLbl = stok <= 0 ? 'Habis' : stok <= 10 ? 'Menipis' : 'Aman';
                    return (
                      <div key={item.id} className="flex items-center justify-between px-3.5 py-2.5 text-xs hover:bg-slate-50">
                        <div className="min-w-0 pr-3">
                          <p className="font-semibold text-slate-800 truncate">{item.nama_barang}</p>
                          <p className="text-[11px] text-slate-400">
                            <span className="font-mono">{item.kode_barang}</span> · {item.kategori} · {formatRupiah(item.harga_jual)}
                          </p>
                        </div>
                        <div className="flex items-center gap-2.5 flex-shrink-0">
                          <span className="font-mono font-bold text-slate-700">
                            {stok} {item.satuan}
                          </span>
                          <span className={`text-[10px] font-semibold px-2 py-0.5 rounded-full ${statusCls}`}>
                            {statusLbl}
                          </span>
                        </div>
                      </div>
                    );
                  })}
                </div>
              ) : (
                <div className="flex-1 flex flex-col items-center justify-center py-8 text-xs text-slate-400">
                  <Icon name="Package" size={28} className="mb-2 text-slate-300" />
                  Belum ada data master barang.
                </div>
              )}

              {/* Ringkasan Master & Transaksi */}
              <div className="grid grid-cols-4 gap-2 pt-1">
                {[
                  { label: 'Rencana Beli', val: counts.rbeli || 0 },
                  { label: 'Dok. BKK',     val: counts.bkk || 0 },
                  { label: 'Rekap BKK',    val: counts.rekap || 0 },
                  { label: 'Ayat Jurnal',  val: counts.jurnal || 0 },
                ].map((s) => (
                  <div key={s.label} className="bg-slate-50 border border-slate-100 rounded-xl p-2.5 text-center">
                    <p className="text-base font-extrabold text-slate-800">{s.val}</p>
                    <p className="text-[10px] text-slate-500 font-medium mt-0.5">{s.label}</p>
                  </div>
                ))}
              </div>
            </div>
          </div>

          {/* Row 4: Transaksi & Aktivitas Terbaru (Tabbed) */}
          <div className="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
            <div className="px-5 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <div>
                <h3 className="text-sm font-bold text-slate-800">Aktivitas &amp; Transaksi Terbaru</h3>
                <p className="text-xs text-slate-400 mt-0.5">Rekam jejak transaksi kas keluar, penjualan kasir, dan audit sistem terkini</p>
              </div>

              <div className="inline-flex bg-slate-100 p-1 rounded-xl self-start sm:self-auto">
                {[
                  { id: 'bkk',   label: `BKK (${recentBkk.length})` },
                  { id: 'sales', label: `Penjualan (${recentSales.length})` },
                  { id: 'audit', label: `Audit Log (${recentAudit.length})` },
                ].map((t) => (
                  <button
                    key={t.id}
                    onClick={() => setActiveTab(t.id)}
                    className={`px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors ${
                      activeTab === t.id
                        ? 'bg-white text-brand-700 shadow-sm'
                        : 'text-slate-500 hover:text-slate-700'
                    }`}
                  >
                    {t.label}
                  </button>
                ))}
              </div>
            </div>

            <div className="overflow-x-auto">
              {activeTab === 'bkk' && (
                <table className="w-full text-left text-xs text-slate-600">
                  <thead className="bg-slate-50 text-slate-500 font-semibold uppercase tracking-wider border-b border-slate-100">
                    <tr>
                      <th className="px-5 py-3">No. BKK</th>
                      <th className="px-5 py-3">Tanggal</th>
                      <th className="px-5 py-3">Keterangan</th>
                      <th className="px-5 py-3">Akun COA</th>
                      <th className="px-5 py-3 text-right">Total Nilai</th>
                      <th className="px-5 py-3 text-center">Aksi</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {recentBkk.length > 0 ? recentBkk.map((row) => (
                      <tr key={row.id} className="hover:bg-slate-50/80 transition-colors">
                        <td className="px-5 py-3 font-mono font-bold text-brand-600">{row.no_bkk}</td>
                        <td className="px-5 py-3 text-slate-500">{formatTanggal(row.tgl)}</td>
                        <td className="px-5 py-3 font-medium text-slate-800">{row.kete || '-'}</td>
                        <td className="px-5 py-3">
                          <code className="bg-slate-100 text-slate-700 px-2 py-0.5 rounded text-[11px]">
                            {row.akun_coa || '-'}
                          </code>
                        </td>
                        <td className="px-5 py-3 text-right font-mono font-bold text-rose-600">
                          {formatRupiah(row.total_nilai)}
                        </td>
                        <td className="px-5 py-3 text-center">
                          {can('ak2') ? (
                            <a
                              href={`/46124026/aktivitas/aktivitas2/lihat_l1H/${row.id}`}
                              className="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-brand-50 text-brand-700 hover:bg-brand-100 font-semibold"
                            >
                              Lihat <Icon name="ExternalLink" size={11} />
                            </a>
                          ) : (
                            <span className="text-slate-400">—</span>
                          )}
                        </td>
                      </tr>
                    )) : (
                      <tr>
                        <td colSpan={6} className="px-5 py-8 text-center text-slate-400">
                          Belum ada transaksi Bukti Kas Keluar tercatat.
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              )}

              {activeTab === 'sales' && (
                <table className="w-full text-left text-xs text-slate-600">
                  <thead className="bg-slate-50 text-slate-500 font-semibold uppercase tracking-wider border-b border-slate-100">
                    <tr>
                      <th className="px-5 py-3">No. Faktur</th>
                      <th className="px-5 py-3">Tanggal</th>
                      <th className="px-5 py-3">Customer</th>
                      <th className="px-5 py-3">Metode Bayar</th>
                      <th className="px-5 py-3 text-right">Total Netto</th>
                      <th className="px-5 py-3 text-right">Laba Kotor</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {recentSales.length > 0 ? recentSales.map((s) => {
                      const laba = Number(s.total_netto || 0) - Number(s.total_hpp || 0);
                      return (
                        <tr key={s.id} className="hover:bg-slate-50/80 transition-colors">
                          <td className="px-5 py-3 font-mono font-bold text-emerald-700">{s.no_faktur}</td>
                          <td className="px-5 py-3 text-slate-500">{formatTanggal(s.tgl_jual)}</td>
                          <td className="px-5 py-3 font-medium text-slate-800">{s.customer || 'Pelanggan Umum'}</td>
                          <td className="px-5 py-3">
                            <span className="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 font-medium text-[11px]">
                              {s.metode_bayar || 'Tunai'}
                            </span>
                          </td>
                          <td className="px-5 py-3 text-right font-mono font-bold text-slate-800">
                            {formatRupiah(s.total_netto)}
                          </td>
                          <td className={`px-5 py-3 text-right font-mono font-semibold ${laba >= 0 ? 'text-emerald-600' : 'text-rose-600'}`}>
                            {formatRupiah(laba)}
                          </td>
                        </tr>
                      );
                    }) : (
                      <tr>
                        <td colSpan={6} className="px-5 py-8 text-center text-slate-400">
                          Belum ada transaksi penjualan tercatat.
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              )}

              {activeTab === 'audit' && (
                <table className="w-full text-left text-xs text-slate-600">
                  <thead className="bg-slate-50 text-slate-500 font-semibold uppercase tracking-wider border-b border-slate-100">
                    <tr>
                      <th className="px-5 py-3">Waktu</th>
                      <th className="px-5 py-3">Pengguna</th>
                      <th className="px-5 py-3">Aksi</th>
                      <th className="px-5 py-3">Modul</th>
                      <th className="px-5 py-3">Keterangan</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-slate-100">
                    {recentAudit.length > 0 ? recentAudit.map((a) => (
                      <tr key={a.id} className="hover:bg-slate-50/80 transition-colors">
                        <td className="px-5 py-3 font-mono text-slate-500 whitespace-nowrap">{formatWaktu(a.waktu)}</td>
                        <td className="px-5 py-3 font-semibold text-slate-800">{a.nama_user || '-'}</td>
                        <td className="px-5 py-3">
                          <span className={`px-2 py-0.5 rounded-full text-[10px] font-bold ${aksiBadgeColor(a.aksi)}`}>
                            {a.aksi}
                          </span>
                        </td>
                        <td className="px-5 py-3 text-slate-600">{a.modul || '-'}</td>
                        <td className="px-5 py-3 text-slate-700">{a.keterangan || '-'}</td>
                      </tr>
                    )) : (
                      <tr>
                        <td colSpan={5} className="px-5 py-8 text-center text-slate-400">
                          Belum ada catatan audit trail.
                        </td>
                      </tr>
                    )}
                  </tbody>
                </table>
              )}
            </div>
          </div>

        </main>
      </div>
    </div>
  );
}

ReactDOM.createRoot(document.getElementById('root')).render(<DashboardAwalApp />);
</script>
</body>
</html>
