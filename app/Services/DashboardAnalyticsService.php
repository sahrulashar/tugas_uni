<?php

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

/**
 * DashboardAnalyticsService
 *
 * Layanan kalkulasi analitik tingkat tinggi untuk Executive Dashboard
 * menggunakan fitur native MySQL 8.0:
 *   - Window Functions: LAG(), SUM() OVER (), DENSE_RANK()
 *   - Conditional Aggregation: Dynamic Pivot Matrix (SUM CASE WHEN)
 *   - Multi-period Financial Consolidation & Pareto Analysis
 *
 * Sesuai konvensi proyek:
 *   - Penamaan method menggunakan suffix `_l1H`
 *   - Mengikuti skema riil: tbbkk_d.nilai, supplier.id_supplier
 */
class DashboardAnalyticsService
{
    protected BaseConnection $db;

    /** Maksimum irisan pada donut komposisi COA (sisanya digabung "Lainnya") */
    protected const DONUT_MAX_SLICE = 8;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect('default');
    }

    // ─────────────────────────────────────────────────────────────────
    //  1. EXECUTIVE KPIS SUMMARY
    // ─────────────────────────────────────────────────────────────────

    /**
     * Mengambil 4 KPI Utama Eksekutif:
     *   - Total Omset Bersih (Net Revenue) + MoM Growth %
     *   - Total Kas Keluar Operasional (BKK) + MoM Outflow %
     *   - Arus Kas Bersih (Net Operating Cashflow)
     *   - Gross Profit Margin (%)
     */
    public function getExecutiveKpis_l1H(?int $year = null, ?int $month = null): array
    {
        $targetYear = $year ?? (int) date('Y');

        // Total Penjualan & HPP tahun ini
        $builderPenjualan = $this->db->table('penjualan')
            ->select('
                COALESCE(SUM(total_netto), 0) AS total_revenue,
                COALESCE(SUM(total_hpp), 0) AS total_hpp,
                COUNT(id) AS total_transaksi
            ')
            ->where('is_deleted', 0)
            ->where('YEAR(tgl_jual)', $targetYear);

        if ($month !== null) {
            $builderPenjualan->where('MONTH(tgl_jual)', $month);
        }
        $salesRow = $builderPenjualan->get()->getRowArray() ?? [
            'total_revenue'   => 0,
            'total_hpp'       => 0,
            'total_transaksi' => 0,
        ];

        // Total Kas Keluar BKK tahun ini
        $builderBkk = $this->db->table('tbbkk b')
            ->select('COALESCE(SUM(d.nilai), 0) AS total_bkk, COUNT(DISTINCT b.id) AS total_bkk_count')
            ->join('tbbkk_d d', 'd.id_bkk = b.id')
            ->where('b.is_deleted', 0)
            ->where('YEAR(b.tgl)', $targetYear);

        if ($month !== null) {
            $builderBkk->where('MONTH(b.tgl)', $month);
        }
        $bkkRow = $builderBkk->get()->getRowArray() ?? [
            'total_bkk'       => 0,
            'total_bkk_count' => 0,
        ];

        $totalRevenue = (float) $salesRow['total_revenue'];
        $totalHpp     = (float) $salesRow['total_hpp'];
        $totalBkk     = (float) $bkkRow['total_bkk'];

        $netCashflow  = $totalRevenue - $totalBkk;
        $grossProfit  = $totalRevenue - $totalHpp;
        $grossMargin  = $totalRevenue > 0 ? round(($grossProfit / $totalRevenue) * 100, 2) : 0.0;

        // Ambil data MoM dari tren bulanan
        $monthlyTrends = $this->getMonthlyCashFlowTrends_l1H($targetYear);
        $latestTrend   = !empty($monthlyTrends['raw']) ? end($monthlyTrends['raw']) : null;

        $revenueMomGrowth = $latestTrend ? (float) ($latestTrend['revenue_mom_pct'] ?? 0.0) : 0.0;
        $outflowMomGrowth = $latestTrend ? (float) ($latestTrend['outflow_mom_pct'] ?? 0.0) : 0.0;

        return [
            'year'                => $targetYear,
            'month'               => $month,
            'total_revenue'       => $totalRevenue,
            'total_hpp'           => $totalHpp,
            'gross_profit'        => $grossProfit,
            'gross_margin_pct'    => $grossMargin,
            'total_bkk'           => $totalBkk,
            'net_cashflow'        => $netCashflow,
            'total_sales_count'   => (int) $salesRow['total_transaksi'],
            'total_bkk_count'     => (int) $bkkRow['total_bkk_count'],
            'revenue_mom_growth'  => $revenueMomGrowth,
            'outflow_mom_growth'  => $outflowMomGrowth,
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  2. WINDOW FUNCTION: TREN ARUS KAS & RUNNING BALANCE
    // ─────────────────────────────────────────────────────────────────

    /**
     * Query 1: Analisis Arus Kas Bulanan dengan Window Functions
     * - SUM(net_cashflow) OVER () -> Running Balance
     * - LAG() OVER () -> Perbandingan bulan sebelumnya (MoM Growth %)
     */
    public function getMonthlyCashFlowTrends_l1H(?int $year = null): array
    {
        $yearFilter = $year ? "WHERE YEAR(mutasi.tgl) = " . (int)$year : "";

        $sql = "
            WITH BulananMutasi AS (
                SELECT 
                    DATE_FORMAT(mutasi.tgl, '%Y-%m') AS periode,
                    SUM(CASE WHEN arus = 'IN' THEN nominal ELSE 0 END) AS total_masuk,
                    SUM(CASE WHEN arus = 'OUT' THEN nominal ELSE 0 END) AS total_keluar,
                    SUM(CASE WHEN arus = 'IN' THEN nominal ELSE -nominal END) AS net_cashflow
                FROM (
                    -- Kas Masuk: Penjualan
                    SELECT tgl_jual AS tgl, total_netto AS nominal, 'IN' AS arus 
                    FROM penjualan 
                    WHERE is_deleted = 0
                    
                    UNION ALL
                    
                    -- Kas Keluar: BKK
                    SELECT b.tgl AS tgl, COALESCE(d.nilai, 0) AS nominal, 'OUT' AS arus 
                    FROM tbbkk b 
                    JOIN tbbkk_d d ON d.id_bkk = b.id 
                    WHERE b.is_deleted = 0
                ) mutasi
                {$yearFilter}
                GROUP BY DATE_FORMAT(mutasi.tgl, '%Y-%m')
            )
            SELECT 
                periode,
                total_masuk,
                total_keluar,
                net_cashflow,
                -- Window Function 1: Saldo Kas Kumulatif Berjalan (Running Balance)
                SUM(net_cashflow) OVER (
                    ORDER BY periode ASC 
                    ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW
                ) AS running_cash_balance,
                -- Window Function 2: Net Cashflow Bulan Sebelumnya
                LAG(net_cashflow, 1, 0) OVER (ORDER BY periode ASC) AS prev_month_cashflow,
                -- Window Function 3: Total Masuk Bulan Sebelumnya
                LAG(total_masuk, 1, 0) OVER (ORDER BY periode ASC) AS prev_month_masuk,
                -- Window Function 4: Total Keluar Bulan Sebelumnya
                LAG(total_keluar, 1, 0) OVER (ORDER BY periode ASC) AS prev_month_keluar,
                -- Hitung MoM Growth untuk Net Cashflow (%)
                ROUND(
                    (net_cashflow - LAG(net_cashflow, 1, net_cashflow) OVER (ORDER BY periode ASC)) 
                    / NULLIF(ABS(LAG(net_cashflow, 1, net_cashflow) OVER (ORDER BY periode ASC)), 0) * 100, 2
                ) AS mom_growth_pct,
                -- Hitung MoM Growth untuk Revenue / Masuk (%)
                ROUND(
                    (total_masuk - LAG(total_masuk, 1, total_masuk) OVER (ORDER BY periode ASC)) 
                    / NULLIF(ABS(LAG(total_masuk, 1, total_masuk) OVER (ORDER BY periode ASC)), 0) * 100, 2
                ) AS revenue_mom_pct,
                -- Hitung MoM Growth untuk Outflow / Keluar (%)
                ROUND(
                    (total_keluar - LAG(total_keluar, 1, total_keluar) OVER (ORDER BY periode ASC)) 
                    / NULLIF(ABS(LAG(total_keluar, 1, total_keluar) OVER (ORDER BY periode ASC)), 0) * 100, 2
                ) AS outflow_mom_pct
            FROM BulananMutasi
            ORDER BY periode ASC
        ";

        $rows = $this->db->query($sql)->getResultArray();

        // Format data untuk siap dikonsumsi ApexCharts
        $categories       = [];
        $seriesInflow     = [];
        $seriesOutflow    = [];
        $seriesNet        = [];
        $seriesCumulative = [];

        foreach ($rows as $r) {
            $categories[]       = $r['periode'];
            $seriesInflow[]     = (float) $r['total_masuk'];
            $seriesOutflow[]    = (float) $r['total_keluar'];
            $seriesNet[]        = (float) $r['net_cashflow'];
            $seriesCumulative[] = (float) $r['running_cash_balance'];
        }

        // Ringkasan kesehatan kas (hanya bulan yang memiliki transaksi)
        $bulanSurplus = 0;
        $bulanDefisit = 0;
        foreach ($rows as $r) {
            if ((float) $r['net_cashflow'] >= 0) {
                $bulanSurplus++;
            } else {
                $bulanDefisit++;
            }
        }

        $totalMasuk  = (float) array_sum(array_column($rows, 'total_masuk'));
        $totalKeluar = (float) array_sum(array_column($rows, 'total_keluar'));

        return [
            'raw'              => $rows,
            'year'             => $year,
            'categories'       => $categories,
            'seriesInflow'     => $seriesInflow,
            'seriesOutflow'    => $seriesOutflow,
            'seriesNet'        => $seriesNet,
            'seriesCumulative' => $seriesCumulative,
            'summary'          => [
                'total_masuk'   => $totalMasuk,
                'total_keluar'  => $totalKeluar,
                'total_net'     => $totalMasuk - $totalKeluar,
                'bulan_aktif'   => count($rows),
                'bulan_surplus' => $bulanSurplus,
                'bulan_defisit' => $bulanDefisit,
            ],
            'sql'              => trim($sql),
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  3. CONDITIONAL AGGREGATION: DYNAMIC PIVOT PENGELUARAN COA
    // ─────────────────────────────────────────────────────────────────

    /**
     * Query 2: Dynamic Pivot Table Pengeluaran Kas per COA (Kuartalan Q1–Q4)
     * Menggunakan Conditional Aggregation SUM(CASE WHEN ...)
     */
    public function getPivotExpensePerCoa_l1H(?int $year = null): array
    {
        $targetYear = $year ?? (int) date('Y');

        $sql = "
            SELECT 
                c.id AS id_coa,
                c.kode_coa,
                c.nama_coa,
                COALESCE(c.tipe, 'Operasional') AS tipe,
                COALESCE(SUM(CASE WHEN MONTH(b.tgl) IN (1,2,3) THEN d.nilai ELSE 0 END), 0) AS q1_expense,
                COALESCE(SUM(CASE WHEN MONTH(b.tgl) IN (4,5,6) THEN d.nilai ELSE 0 END), 0) AS q2_expense,
                COALESCE(SUM(CASE WHEN MONTH(b.tgl) IN (7,8,9) THEN d.nilai ELSE 0 END), 0) AS q3_expense,
                COALESCE(SUM(CASE WHEN MONTH(b.tgl) IN (10,11,12) THEN d.nilai ELSE 0 END), 0) AS q4_expense,
                COALESCE(SUM(d.nilai), 0) AS total_tahunan
            FROM tbbkk_d d
            JOIN tbbkk b ON b.id = d.id_bkk AND b.is_deleted = 0
            JOIN coa c ON c.id = d.id_coa
            WHERE YEAR(b.tgl) = ?
            GROUP BY c.id, c.kode_coa, c.nama_coa, c.tipe
            ORDER BY total_tahunan DESC
        ";

        $rows = $this->db->query($sql, [$targetYear])->getResultArray();

        // Data untuk Donut Chart: Komposisi Biaya per Akun / Tipe
        // Donut dengan irisan terlalu banyak sulit dibaca, sehingga akun
        // di luar Top-N digabung menjadi satu irisan "Lainnya".
        $donutLabels = [];
        $donutSeries = [];
        $totalAll    = array_sum(array_column($rows, 'total_tahunan'));

        $topDonut = array_slice($rows, 0, self::DONUT_MAX_SLICE);
        $sisaRows = array_slice($rows, self::DONUT_MAX_SLICE);

        foreach ($topDonut as $r) {
            $donutLabels[] = $r['kode_coa'] . ' - ' . $r['nama_coa'];
            $donutSeries[] = (float) $r['total_tahunan'];
        }

        if (!empty($sisaRows)) {
            $donutLabels[] = 'Lainnya (' . count($sisaRows) . ' akun)';
            $donutSeries[] = (float) array_sum(array_column($sisaRows, 'total_tahunan'));
        }

        return [
            'raw'          => $rows,
            'year'         => $targetYear,
            'total_all'    => (float) $totalAll,
            'donutLabels'  => $donutLabels,
            'donutSeries'  => $donutSeries,
            'jumlah_akun'  => count($rows),
            'ada_lainnya'  => !empty($sisaRows),
            'sql'          => trim($sql),
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  4. WINDOW FUNCTION: PARETO RANKING PRODUK (DENSE_RANK)
    // ─────────────────────────────────────────────────────────────────

    /**
     * Query 3: Analisis Pareto Profitabilitas Produk (DENSE_RANK & Cumulative Share)
     */
    public function getParetoProducts_l1H(int $limit = 10): array
    {
        $sql = "
            WITH ProductPerformance AS (
                SELECT 
                    pd.kode_barang,
                    pd.nama_barang,
                    COALESCE(b.kategori, 'Umum') AS kategori,
                    SUM(pd.qty) AS total_unit_terjual,
                    SUM(pd.subtotal) AS total_omset,
                    SUM(pd.subtotal - (pd.qty * pd.hpp_satuan)) AS total_laba_kotor
                FROM penjualan_d pd
                JOIN penjualan p ON p.id = pd.id_penjualan AND p.is_deleted = 0
                LEFT JOIN barang b ON b.kode_barang = pd.kode_barang
                GROUP BY pd.kode_barang, pd.nama_barang, b.kategori
            )
            SELECT 
                kode_barang,
                nama_barang,
                kategori,
                total_unit_terjual,
                total_omset,
                total_laba_kotor,
                -- Window Function 1: Peringkat Profitabilitas Produk
                DENSE_RANK() OVER (ORDER BY total_laba_kotor DESC) AS profit_rank,
                -- Window Function 2: Kontribusi Kumulatif terhadap Total Laba (%)
                ROUND(
                    SUM(total_laba_kotor) OVER (
                        ORDER BY total_laba_kotor DESC 
                        ROWS BETWEEN UNBOUNDED PRECEDING AND CURRENT ROW
                    ) / NULLIF(SUM(total_laba_kotor) OVER (), 0) * 100, 2
                ) AS cumulative_profit_pct
            FROM ProductPerformance
            ORDER BY profit_rank ASC
            LIMIT {$limit}
        ";

        $rows = $this->db->query($sql)->getResultArray();

        $labels = [];
        $profit = [];
        $omset  = [];

        foreach ($rows as $r) {
            $labels[] = $r['nama_barang'];
            $profit[] = (float) $r['total_laba_kotor'];
            $omset[]  = (float) $r['total_omset'];
        }

        return [
            'raw'    => $rows,
            'labels' => $labels,
            'profit' => $profit,
            'omset'  => $omset,
            'sql'    => trim($sql),
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  5. WINDOW FUNCTION: KONSENTRASI BELANJA SUPPLIER (DENSE_RANK)
    // ─────────────────────────────────────────────────────────────────

    /**
     * Query 4: Analisis Konsentrasi Pembayaran ke Vendor/Supplier
     *
     * Sumber data = PEMBAYARAN RIIL (BKK), bukan rencana beli:
     *   tbbkk_d -> tbrbeli_d (id_rbeli_d) -> tbrbeli (id_supp) -> supplier
     * Hanya Top-N supplier yang ditampilkan; sisanya digabung "Lainnya"
     * agar grafik bar horizontal tetap mudah dibaca.
     */
    public function getSupplierConcentration_l1H(int $limit = 8, ?int $year = null): array
    {
        $limit      = max(1, $limit);
        $yearFilter = $year ? 'AND YEAR(b.tgl) = ' . (int) $year : '';

        $sql = "
            WITH SupplierPayment AS (
                SELECT 
                    s.id_supplier,
                    s.kode_supplier,
                    s.nama_supplier,
                    COUNT(DISTINCT b.id) AS total_transaksi,
                    COALESCE(SUM(d.nilai), 0) AS total_pengeluaran
                FROM tbbkk_d d
                JOIN tbbkk b      ON b.id = d.id_bkk AND b.is_deleted = 0
                JOIN tbrbeli_d rd ON rd.id = d.id_rbeli_d
                JOIN tbrbeli rb   ON rb.id = rd.id_rbeli
                JOIN supplier s   ON s.id_supplier = rb.id_supp
                WHERE 1 = 1 {$yearFilter}
                GROUP BY s.id_supplier, s.kode_supplier, s.nama_supplier
            )
            SELECT 
                kode_supplier,
                nama_supplier,
                total_transaksi,
                total_pengeluaran,
                -- Window Function 1: Peringkat Pembayaran Supplier
                DENSE_RANK() OVER (ORDER BY total_pengeluaran DESC) AS rank_supplier,
                -- Window Function 2: Pangsa Pembayaran terhadap Total (%)
                ROUND(
                    total_pengeluaran / NULLIF(SUM(total_pengeluaran) OVER (), 0) * 100, 2
                ) AS share_pengeluaran_pct
            FROM SupplierPayment
            ORDER BY total_pengeluaran DESC, nama_supplier ASC
        ";

        $allRows = $this->db->query($sql)->getResultArray();

        $totalAll      = (float) array_sum(array_column($allRows, 'total_pengeluaran'));
        $totalSupplier = count($allRows);
        $rows          = array_slice($allRows, 0, $limit);
        $sisaRows      = array_slice($allRows, $limit);

        $labels = [];
        $series = [];
        $shares = [];

        foreach ($rows as $r) {
            $labels[] = $r['nama_supplier'];
            $series[] = (float) $r['total_pengeluaran'];
            $shares[] = (float) $r['share_pengeluaran_pct'];
        }

        // Sisa supplier di luar Top-N digabung menjadi satu bar "Lainnya"
        $nilaiLainnya  = (float) array_sum(array_column($sisaRows, 'total_pengeluaran'));
        $jumlahLainnya = count($sisaRows);
        $shareLainnya  = $totalAll > 0 ? round($nilaiLainnya / $totalAll * 100, 2) : 0.0;

        if ($jumlahLainnya > 0) {
            $labels[] = 'Lainnya (' . $jumlahLainnya . ' supplier)';
            $series[] = $nilaiLainnya;
            $shares[] = $shareLainnya;
        }

        return [
            'raw'               => $rows,
            'year'              => $year,
            'limit'             => $limit,
            'labels'            => $labels,
            'series'            => $series,
            'shares'            => $shares,
            'total_all'         => $totalAll,
            'total_supplier'    => $totalSupplier,
            'jumlah_lainnya'    => $jumlahLainnya,
            'nilai_lainnya'     => $nilaiLainnya,
            'share_lainnya_pct' => $shareLainnya,
            'sql'               => trim($sql),
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  6. KOMPOSISI SALDO PER AKUN KAS (KAS & BANK)
    // ─────────────────────────────────────────────────────────────────

    /**
     * Komposisi saldo kas per akun (Kas Tangan, Kas Kecil, Kas BCA, dll).
     *
     * Saldo akhir dihitung mengikuti aturan bisnis SaldoService:
     *   Saldo normal Debit : saldo_awal + mutasi_debit - mutasi_kredit
     * Akun dengan saldo <= 0 berstatus "Perlu Topping Up" karena tidak
     * akan dapat dipakai sebagai sumber dana BKK (cekSaldoCukup).
     */
    public function getCashAccountBalanceComposition_l1H(): array
    {
        $sql = "
            SELECT
                c.kode_coa,
                c.nama_coa,
                c.tipe,
                COALESCE(c.saldo_awal, 0) AS saldo_awal,
                COALESCE(SUM(j.debit), 0) AS mutasi_debit,
                COALESCE(SUM(j.kredit), 0) AS mutasi_kredit,
                -- Saldo akhir akun kas (saldo normal Debit)
                COALESCE(c.saldo_awal, 0) + COALESCE(SUM(j.debit), 0) - COALESCE(SUM(j.kredit), 0) AS saldo_akhir
            FROM coa c
            LEFT JOIN jurnal_umum_d j ON j.kode_coa = c.kode_coa COLLATE utf8mb4_general_ci
            WHERE c.is_off = 0
              AND c.is_header = 'D'
              AND c.saldo_normal = 'Debit'
              AND (c.tipe = 'kasbank' OR LOWER(c.nama_coa) LIKE 'kas%')
            GROUP BY c.id, c.kode_coa, c.nama_coa, c.tipe, c.saldo_awal
            ORDER BY saldo_akhir DESC, c.kode_coa ASC
        ";

        $rows = $this->db->query($sql)->getResultArray();

        $labels = [];
        $series = [];
        $total  = 0.0;

        foreach ($rows as &$r) {
            $saldo = round((float) $r['saldo_akhir'], 2);
            $r['saldo_akhir'] = $saldo;
            $r['status'] = $saldo <= 0 ? 'Perlu Topping Up' : 'Siap Digunakan';

            $labels[] = $r['kode_coa'] . ' - ' . $r['nama_coa'];
            $series[] = $saldo > 0 ? $saldo : 0.0;
            $total   += $saldo;
        }
        unset($r);

        return [
            'raw'        => $rows,
            'labels'     => $labels,
            'series'     => $series,
            'total_saldo'=> round($total, 2),
            'jumlah_akun'=> count($rows),
            'sql'        => trim($sql),
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  7. ACTIONABLE AUDIT: PENGELUARAN BERNILAI TINGGI (THRESHOLD ALERTS)
    // ─────────────────────────────────────────────────────────────────

    /**
     * Mendeteksi pengeluaran kas bernilai tinggi (melebihi ambang batas)
     * untuk evaluasi dan audit direksi.
     */
    public function getHighValueOutflows_l1H(float $threshold = 500000.00, int $limit = 10): array
    {
        $sql = "
            SELECT 
                b.id,
                b.no_bkk,
                b.tgl,
                b.kete,
                d.nilai,
                c.kode_coa,
                c.nama_coa
            FROM tbbkk b
            JOIN tbbkk_d d ON d.id_bkk = b.id
            JOIN coa c ON c.id = d.id_coa
            WHERE b.is_deleted = 0 
              AND d.nilai >= ?
            ORDER BY d.nilai DESC
            LIMIT ?
        ";

        return $this->db->query($sql, [$threshold, $limit])->getResultArray();
    }

    // ─────────────────────────────────────────────────────────────────
    //  8. DASHBOARD AWAL (RINGKASAN OPERASIONAL & STATUS SISTEM)
    // ─────────────────────────────────────────────────────────────────

    /**
     * Mengambil data real-time untuk Dashboard Awal (Beranda / Landing Page)
     * yang dapat diakses seluruh pengguna terautentikasi pasca login.
     */
    public function getInitialDashboardData_l1H(?int $year = null, ?int $month = null): array
    {
        $targetYear  = $year  ?? (int) date('Y');
        $targetMonth = $month ?? (int) date('n');

        $namaBulan = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];

        // 1. Komposisi Saldo Kas & Bank terkini
        $kasSaldo      = $this->getCashAccountBalanceComposition_l1H();
        $kasRows       = $kasSaldo['raw'] ?? [];
        $akunTopUp     = 0;
        $akunSiap      = 0;
        foreach ($kasRows as $k) {
            if ((float) ($k['saldo_akhir'] ?? 0) <= 0) {
                $akunTopUp++;
            } else {
                $akunSiap++;
            }
        }

        // 2. KPI Bulan Berjalan & Tahun Berjalan
        $kpiBulan = $this->getExecutiveKpis_l1H($targetYear, $targetMonth);
        $kpiTahun = $this->getExecutiveKpis_l1H($targetYear, null);

        // 3. Jumlah Master Data & Dokumen Aktif
        $masterCounts = [
            'coa'      => (int) $this->db->table('coa')->where('is_off', 0)->countAllResults(),
            'supplier' => (int) $this->db->table('supplier')->where('status', 'Aktif')->countAllResults(),
            'karyawan' => (int) $this->db->table('karyawan')->where('status', 'Aktif')->countAllResults(),
            'barang'   => (int) $this->db->table('barang')->where('is_deleted', 0)->countAllResults(),
            'rbeli'    => (int) $this->db->table('tbrbeli')->where('is_deleted', 0)->countAllResults(),
            'bkk'      => (int) $this->db->table('tbbkk')->where('is_deleted', 0)->countAllResults(),
            'rekap'    => (int) $this->db->table('tbrecord')->where('is_deleted', 0)->countAllResults(),
            'jurnal'   => (int) $this->db->table('jurnal_umum')->countAllResults(),
        ];

        // 4. Status Keseimbangan Neraca Saldo (Trial Balance)
        $neracaService = new NeracaSaldoService();
        $neracaRaw     = $neracaService->ambilNeracaSaldoDariDb($this->db);
        $neracaStatus  = [
            'is_balance'       => (bool) ($neracaRaw['is_balance'] ?? false),
            'tot_akhir_debit'  => (float) ($neracaRaw['tot_akhir_debit'] ?? 0),
            'tot_akhir_kredit' => (float) ($neracaRaw['tot_akhir_kredit'] ?? 0),
            'selisih'          => (float) ($neracaRaw['selisih'] ?? 0),
            'jumlah_akun'      => count($neracaRaw['baris'] ?? []),
        ];

        // 5. Pantauan Stok Barang (Top 5 stok terendah)
        $lowStockRows = $this->db->table('barang')
            ->select('id, kode_barang, nama_barang, kategori, stok, satuan, harga_jual')
            ->where('is_deleted', 0)
            ->orderBy('stok', 'ASC')
            ->orderBy('nama_barang', 'ASC')
            ->limit(5)
            ->get()
            ->getResultArray();

        $lowStockCount = 0;
        foreach ($lowStockRows as &$brg) {
            $stokVal = (float) ($brg['stok'] ?? 0);
            $brg['stok']   = $stokVal;
            $brg['is_low'] = $stokVal <= 10;
            if ($brg['is_low']) {
                $lowStockCount++;
            }
        }
        unset($brg);

        // 6. Transaksi BKK Terbaru (6 transaksi)
        $recentBkk = $this->db->query("
            SELECT
                b.id,
                b.no_bkk,
                b.tgl,
                b.kete,
                COALESCE(SUM(d.nilai), 0) AS total_nilai,
                COUNT(d.id) AS jumlah_item,
                GROUP_CONCAT(DISTINCT c.kode_coa ORDER BY c.kode_coa SEPARATOR ', ') AS akun_coa
            FROM tbbkk b
            LEFT JOIN tbbkk_d d ON d.id_bkk = b.id
            LEFT JOIN coa c ON c.id = d.id_coa
            WHERE b.is_deleted = 0
            GROUP BY b.id, b.no_bkk, b.tgl, b.kete
            ORDER BY b.tgl DESC, b.id DESC
            LIMIT 6
        ")->getResultArray();

        foreach ($recentBkk as &$bkk) {
            $bkk['total_nilai'] = (float) ($bkk['total_nilai'] ?? 0);
            $bkk['jumlah_item'] = (int) ($bkk['jumlah_item'] ?? 0);
        }
        unset($bkk);

        // 7. Transaksi Penjualan Terbaru (6 faktur)
        $recentSales = $this->db->table('penjualan')
            ->select('id, no_faktur, tgl_jual, customer, total_netto, total_hpp, metode_bayar')
            ->where('is_deleted', 0)
            ->orderBy('tgl_jual', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit(6)
            ->get()
            ->getResultArray();

        foreach ($recentSales as &$sale) {
            $sale['total_netto'] = (float) ($sale['total_netto'] ?? 0);
            $sale['total_hpp']   = (float) ($sale['total_hpp'] ?? 0);
        }
        unset($sale);

        // 8. Log Audit Terbaru (6 aktivitas)
        $recentAudits = $this->db->table('audit_log')
            ->select('id, nama_user, aksi, modul, tabel_terdampak, keterangan, waktu')
            ->orderBy('waktu', 'DESC')
            ->orderBy('id', 'DESC')
            ->limit(6)
            ->get()
            ->getResultArray();

        return [
            'periode' => [
                'year'        => $targetYear,
                'month'       => $targetMonth,
                'label_bulan' => ($namaBulan[$targetMonth] ?? 'Bulan') . ' ' . $targetYear,
            ],
            'summary' => [
                'total_saldo_kas'               => (float) ($kasSaldo['total_saldo'] ?? 0),
                'jumlah_akun_kas'               => count($kasRows),
                'akun_siap'                     => $akunSiap,
                'akun_perlu_topup'              => $akunTopUp,
                'penjualan_bulan_ini'           => (float) $kpiBulan['total_revenue'],
                'transaksi_penjualan_bulan_ini' => (int) $kpiBulan['total_sales_count'],
                'penjualan_tahun_ini'           => (float) $kpiTahun['total_revenue'],
                'transaksi_penjualan_tahun_ini' => (int) $kpiTahun['total_sales_count'],
                'bkk_bulan_ini'                 => (float) $kpiBulan['total_bkk'],
                'transaksi_bkk_bulan_ini'       => (int) $kpiBulan['total_bkk_count'],
                'bkk_tahun_ini'                 => (float) $kpiTahun['total_bkk'],
                'transaksi_bkk_tahun_ini'       => (int) $kpiTahun['total_bkk_count'],
                'net_bulan_ini'                 => (float) $kpiBulan['net_cashflow'],
                'net_tahun_ini'                 => (float) $kpiTahun['net_cashflow'],
                'gross_margin_tahun_ini'        => (float) $kpiTahun['gross_margin_pct'],
                'low_stock_count'               => $lowStockCount,
            ],
            'master_counts' => $masterCounts,
            'neraca'        => $neracaStatus,
            'kas_accounts'  => $kasRows,
            'low_stock'     => $lowStockRows,
            'recent_bkk'    => $recentBkk,
            'recent_sales'  => $recentSales,
            'recent_audits' => $recentAudits,
        ];
    }

    // ─────────────────────────────────────────────────────────────────
    //  9. DEMO DATASET INJECTOR (MULTI-MONTH EXECUTIVE SIMULATOR)
    // ─────────────────────────────────────────────────────────────────

    /**
     * Menyuntikkan transaksi simulasi multi-bulan (Juli–Oktober 2026)
     * untuk keperluan demonstrasi praktikum dan pengujian visualisasi grafik.
     * Menggunakan flag prefix `[DEMO-P10]` agar mudah diidentifikasi & di-rollback.
     */
    public function injectDemoDataset_l1H(): array
    {
        $this->db->transStart();

        // 1. Bersihkan demo data lama jika ada
        $this->resetDemoDataset_l1H(false);

        // 2. Daftar bulan simulasi tahun 2026
        $simulasiBulan = [
            ['tgl' => '2026-07-15', 'omset' => 4500000, 'hpp' => 2700000, 'bkk' => 1800000, 'coa' => 24],
            ['tgl' => '2026-07-28', 'omset' => 5200000, 'hpp' => 3120000, 'bkk' => 2100000, 'coa' => 13],
            ['tgl' => '2026-08-12', 'omset' => 6800000, 'hpp' => 4080000, 'bkk' => 2900000, 'coa' => 24],
            ['tgl' => '2026-08-25', 'omset' => 7400000, 'hpp' => 4440000, 'bkk' => 3200000, 'coa' => 13],
            ['tgl' => '2026-09-10', 'omset' => 8900000, 'hpp' => 5340000, 'bkk' => 4100000, 'coa' => 24],
            ['tgl' => '2026-09-22', 'omset' => 9600000, 'hpp' => 5760000, 'bkk' => 4300000, 'coa' => 13],
            ['tgl' => '2026-10-05', 'omset' => 11200000, 'hpp' => 6720000, 'bkk' => 5100000, 'coa' => 24],
            ['tgl' => '2026-10-18', 'omset' => 12500000, 'hpp' => 7500000, 'bkk' => 5600000, 'coa' => 13],
        ];

        $insertedSales = 0;
        $insertedBkk   = 0;

        foreach ($simulasiBulan as $idx => $s) {
            $noFaktur = sprintf('[DEMO-P10]-INV-%03d', $idx + 1);
            $noBkk    = sprintf('[DEMO-P10]-BKK-%03d', $idx + 1);

            // Insert Penjualan
            $this->db->table('penjualan')->insert([
                'no_faktur'    => $noFaktur,
                'tgl_jual'     => $s['tgl'],
                'customer'     => 'Customer Eksekutif ' . ($idx + 1),
                'total_bruto'  => $s['omset'],
                'diskon'       => 0,
                'total_netto'  => $s['omset'],
                'total_hpp'    => $s['hpp'],
                'metode_bayar' => 'Transfer',
                'id_user'      => 1,
                'is_deleted'   => 0,
                'created_at'   => $s['tgl'] . ' 10:00:00',
            ]);
            $idPenjualan = $this->db->insertID();

            // Insert Detail Penjualan
            $this->db->table('penjualan_d')->insert([
                'id_penjualan' => $idPenjualan,
                'kode_barang'  => ($idx % 2 === 0) ? 'BRG-001' : 'BRG-003',
                'nama_barang'  => ($idx % 2 === 0) ? 'Kopi Arabika Specialty 250g' : 'Sirup Vanila Gourmet 750ml',
                'qty'          => 10,
                'harga_satuan' => $s['omset'] / 10,
                'hpp_satuan'   => $s['hpp'] / 10,
                'subtotal'     => $s['omset'],
            ]);
            $insertedSales++;

            // Insert Header BKK
            $this->db->table('tbbkk')->insert([
                'no_bkk'     => $noBkk,
                'tgl'        => $s['tgl'],
                'kete'       => 'Operasional Bulanan Demo P10',
                'is_deleted' => 0,
            ]);
            $idBkk = $this->db->insertID();

            // Insert Detail BKK
            $this->db->table('tbbkk_d')->insert([
                'id_bkk'     => $idBkk,
                'id_rbeli_d' => null,
                'nilai'      => $s['bkk'],
                'id_coa'     => $s['coa'],
                'id_coa_kb'  => 1,
            ]);
            $insertedBkk++;
        }

        $this->db->transComplete();

        return [
            'status'         => $this->db->transStatus(),
            'inserted_sales' => $insertedSales,
            'inserted_bkk'   => $insertedBkk,
            'message'        => "Berhasil menyuntikkan {$insertedSales} transaksi penjualan & {$insertedBkk} transaksi BKK multi-bulan.",
        ];
    }

    /**
     * Menghapus seluruh dataset demo [DEMO-P10]
     */
    public function resetDemoDataset_l1H(bool $useTrans = true): array
    {
        if ($useTrans) {
            $this->db->transStart();
        }

        // Ambil ID penjualan demo
        $salesDemos = $this->db->table('penjualan')
            ->select('id')
            ->like('no_faktur', '[DEMO-P10]')
            ->get()->getResultArray();

        if (!empty($salesDemos)) {
            $salesIds = array_column($salesDemos, 'id');
            $this->db->table('penjualan_d')->whereIn('id_penjualan', $salesIds)->delete();
            $this->db->table('penjualan')->whereIn('id', $salesIds)->delete();
        }

        // Ambil ID BKK demo
        $bkkDemos = $this->db->table('tbbkk')
            ->select('id')
            ->like('no_bkk', '[DEMO-P10]')
            ->get()->getResultArray();

        if (!empty($bkkDemos)) {
            $bkkIds = array_column($bkkDemos, 'id');
            $this->db->table('tbbkk_d')->whereIn('id_bkk', $bkkIds)->delete();
            $this->db->table('tbbkk')->whereIn('id', $bkkIds)->delete();
        }

        if ($useTrans) {
            $this->db->transComplete();
        }

        return [
            'status'  => true,
            'message' => 'Dataset simulasi demo berhasil dibersihkan.',
        ];
    }
}
