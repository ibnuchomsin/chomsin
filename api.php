<?php
/**
 * ============================================================
 * KAIZEN IT SYSTEM — HSE PORTAL  |  REST API  v2 (HARDENED)
 * ============================================================
 * Perubahan v2:
 *  1. SESSION AUTH  : login membuat sesi server (cookie). Semua operasi data
 *                     (getInitialData, list, saveRecord, deleteRecord) WAJIB sesi.
 *  2. BCRYPT        : password disimpan sebagai hash (password_hash). Password
 *                     lama (plain) otomatis di-upgrade saat login. Baru diset
 *                     selalu di-hash. Hash yang dikirim balik oleh form edit
 *                     user otomatis di-skip (tidak double-hash).
 *  3. UPLOADS       : foto/berkas base64 dari app di-decode ke folder uploads/,
 *                     kolom DB hanya menyimpan path (hemat ruang database).
 *  4. REMINDERS     : op khusus untuk temuan Gemba HSE yang mendekati/lewat
 *                     jatuh tempo (due_date) — dipakai banner + tombol WA.
 *
 * Endpoint:
 *  POST {op:"login"}                                  -> sesi + user
 *  POST {op:"logout"}                                 -> hapus sesi
 *  GET  ?op=getInitialData   (butuh sesi)
 *  GET  ?op=list&sheet=...   (butuh sesi)
 *  GET  ?op=reminders        (butuh sesi)  -> temuan mendekati/lewat due
 *  POST {op:"saveRecord", sheetName, record}   (butuh sesi)
 *  POST {op:"deleteRecord", sheetName, recordId} (butuh sesi)
 *  POST {op:"connectionTest"}                        -> tanpa sesi (alive check)
 */
require __DIR__ . '/config.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: same-origin');
header_remove('X-Powered-By');   // jangan bocorkan versi PHP

/* ------------------------------------------------------------
 * Konfigurasi upload & reminder
 * ------------------------------------------------------------ */
const UPLOAD_DIR = __DIR__ . '/uploads';           // C:\xampp\htdocs\kaizen\uploads
const UPLOAD_WEB = '/kaizen/uploads';              // path URL absolut dari web root
const MAX_UPLOAD_BYTES = 6 * 1024 * 1024;          // max 6MB per foto/berkas
// Foto profil: batas dimensi mencegah decompression bomb / memori berlebih
const PROFILE_PHOTO_MAX_SIDE = 4096;
const PROFILE_PHOTO_MAX_PIXELS = 16000000;
const PROFILE_PHOTO_PREFIX = 'users-photo-';
const REMINDER_HOUR_REFRESH_DAYS = 3;              // ambang: <=3 hari menuju due_date

// Rate limit login: file throttle di folder tools/ (sudah diblokir dari web)
const LOGIN_WINDOW_SECONDS   = 900;   // 15 menit
const LOGIN_MAX_PER_ACCOUNT  = 5;     // gagal per IP+username
const LOGIN_MAX_PER_IP       = 20;    // gagal per IP (semua username)
const LOGIN_ATTEMPT_FILE     = __DIR__ . '/tools/data/login_attempts.json';
const LOGIN_ATTEMPT_MAX_AGE  = 604800; // simpan 7 hari
const LOGIN_ATTEMPT_MAX_ROWS = 5000;   // batas ukuran file saat diserang
// Master Material: daftar referensi kecil, disimpan sebagai JSON di tools/data/
// (folder tools sudah diblokir dari web). Tidak perlu tabel/izin CREATE MySQL.
const MASTER_MATERIAL_FILE   = __DIR__ . '/tools/data/master_materials.json';
// Riwayat perubahan harga Master Produk / Material / Curah (satu tabel MySQL)
const PRICE_HISTORY_TABLE    = 'master_price_history';
$IMG_EXTS  = ['jpeg','jpg','png','gif','webp'];
$DOC_EXTS  = ['pdf','doc','docx','xls','xlsx','csv','txt'];

if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0775, true);

/* ------------------------------------------------------------
 * SESSION AUTH
 * ------------------------------------------------------------ */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/mfa.php';   // MFA / verifikasi dua langkah (OTP email & WhatsApp)
@ini_set('display_errors', '0');   // jangan bocorkan error PHP ke output JSON
kaizenSessionStart();

function requireAuth(): void {
    if (!isAuthed()) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Sesi berakhir. Silakan login ulang.', 'code' => 'SESSION_EXPIRED'], JSON_UNESCAPED_UNICODE);
        exit;
    }
}
/** Master Data (Produk/Customer/Supplier/Curah/Material) hanya Admin & Superadmin. */
function requireMasterAdmin(): void {
    if (!in_array($_SESSION['kaizen_role'] ?? '', ['superadmin', 'admin'], true)) {
        fail('Tidak diizinkan: Master Data hanya untuk Admin.', 403);
    }
}

/* ------------------------------------------------------------
 * Definisi koleksi: table, kolom, pemetaan nama, tipe khusus
 * ------------------------------------------------------------ */
$MAP = [
    'loginCount' => 'login_count',  'createdAt' => 'created_at',
    'creatorName' => 'creator_name','picTechnician' => 'pic_technician',
    'divisiPic' => 'divisi_pic',
    'afterDesc' => 'after_description', 'afterImg' => 'after_image',
    'beforeDesc' => 'before_description', 'beforeImg' => 'before_image',
    'dueDate' => 'due_date',        'purchaseDate' => 'purchase_date',
    'serviceCost' => 'service_cost','userLocation' => 'user_location',
    'folderId' => 'folder_id',      'fileType' => 'file_type',
    'fileData' => 'file_data',      'fileUrl' => 'file_url',
    'desc' => 'description',
    // Tanda tangan QC Lab (Release Note / Hasil Analisa)
    'signDibuat' => 'sign_dibuat',  'signDiperiksa' => 'sign_diperiksa',
    'signDiketahui' => 'sign_diketahui',
    // Master Data (mirror QMS): Master Produk & Master Customer
    'partNo' => 'part_no',          'partName' => 'part_name',
    'sizeVal' => 'size_val',        'sizeStr' => 'size_str',
    'minStock' => 'min_stock',      'maxStock' => 'max_stock',
    'currentStock' => 'current_stock', 'customerName' => 'customer_name',
    'custId' => 'cust_id',
    // Master Data Supplier & Curah
    'supId' => 'sup_id',            'curahId' => 'curah_id',
    // Warehouse: Loading Order (hasil OCR kamera/PDF)
    'orderNo' => 'order_no',        'driverName' => 'driver_name',
    'deliveryNote' => 'delivery_note',
    'vehicleNumber' => 'vehicle_number', 'fillingPoint' => 'filling_point',
    'sealNumber' => 'seal_number',  'sealBottom' => 'seal_bottom',
    'curahName' => 'curah_name',    'batchNo' => 'batch_no',
    'qtyUnit' => 'qty_unit',        'attachmentPath' => 'attachment_path',
    'ocrText' => 'ocr_text',
    // Warehouse: Planning Pengambilan Curah & Material
    'pickupDate' => 'pickup_date',
    'materialId' => 'material_id',  'materialName' => 'material_name',
    'supplierName' => 'supplier_name',
];
$REVERSE = array_flip($MAP);

$DATETIME_COLS = ['created_at'];
$DATE_COLS     = ['due_date', 'purchase_date', 'pickup_date'];

// kolom berkas foto/berkas yang otomatis dipindah ke folder uploads/
$FILE_IMAGE_COLS = ['image','after_image','before_image','photo','sign_dibuat','sign_diperiksa','sign_diketahui','attachment_path'];
$FILE_DOC_COLS   = ['file_data'];

$TABLES = [
    'Users' => [
        'table' => 'users',
        'cols'  => ['id','username','name','photo','role','dept','status','password','permissions','login_count','created_at'],
        'json'  => ['permissions'],
        'num'   => ['login_count'],
    ],
    'Tickets' => [
        'table' => 'tickets',
        'cols'  => ['id','title','description','priority','status','image','creator_name','divisi_pic','pic_technician','after_description','after_image','created_at'],
    ],
    'Assets' => [
        'table' => 'assets',
        'cols'  => ['id','code','category','name','serial','assignee','user_location','lifespan','service_cost','status','purchase_date','specs','image'],
        'num'   => ['service_cost'],
    ],
    'Gemba' => [
        'table' => 'gemba_findings',
        'cols'  => ['id','title','kategori','area','location','priority','status','due_date','pic','divisi','before_description','before_image','after_description','after_image','reporter','created_at'],
    ],
    'GembaQc' => [
        'table' => 'gemba_qc_findings',
        'cols'  => ['id','title','area','location','priority','status','due_date','pic','divisi','before_description','before_image','after_description','after_image','reporter','created_at'],
    ],
    'Logins' => [
        'table' => 'login_log',
        'cols'  => ['id','username','full_name','created_at'],
    ],
    'Documents' => [
        'table' => 'documents',
        'cols'  => ['id','title','category','filename','file_type','file_data','file_url','uploader','description','folder_id','created_at'],
    ],
    'Folders' => [
        'table' => 'folders',
        'cols'  => ['id','name','category','created_at'],
    ],
    // Sub-modul Quality Control (mirror QMS): satu tabel, dibedakan kolom `category`
    // ('lab'|'patrol'|'outgoing'|'receiving'|'report_supplier'|'emp_*'|'scan').
    // Kolom `note` = teks biasa; kategori report_supplier & lab menyimpan JSON string di dalamnya.
    // Kolom sign_* = path gambar tanda tangan di uploads/ (dipindah otomatis via $FILE_IMAGE_COLS).
    'Qc' => [
        'table' => 'qc_records',
        'cols'  => ['id','category','date','time','ref','item','param','inspector','status','note','sign_dibuat','sign_diperiksa','sign_diketahui','pic','created_at'],
    ],
    // Master Data (mirror QMS #products / #customers): dikelola Admin & Superadmin
    'Products' => [
        'table' => 'master_products',
        'cols'  => ['id','part_no','part_name','brand','size_val','size_str','min_stock','max_stock','current_stock','customer_name','price','status','created_at'],
        'num'   => ['size_val','min_stock','max_stock','current_stock'],
    ],
    'Customers' => [
        'table' => 'master_customers',
        'cols'  => ['id','cust_id','name','address','status','created_at'],
    ],
    'Suppliers' => [
        'table' => 'master_suppliers',
        'cols'  => ['id','sup_id','name','address','contact','status','created_at'],
    ],
    'Curahs' => [
        'table' => 'master_curahs',
        'cols'  => ['id','curah_id','name','unit','price','description','status','created_at'],
    ],
    // Transaksi gudang (Warehouse inbound/outbound): id "WH-<ts>-<i>" dari client.
    // partNo/partName dipetakan otomatis ke part_no/part_name via $MAP,
    // createdAt -> created_at ($DATETIME_COLS). qty numeric.
    'WhTx' => [
        'table' => 'wh_tx',
        'cols'  => ['id','type','date','customer','part_no','part_name','qty','note','pic','created_at'],
        'num'   => ['qty'],
    ],
    // Warehouse: Loading Order (foto kamera / PDF/JPEG di-OCR di browser).
    // attachmentPath -> /kaizen/uploads/... (berkas asli), ocrText = teks mentah OCR.
    'WhLoading' => [
        'table' => 'wh_loading_orders',
        'cols'  => ['id','date','delivery_note','order_no','driver_name','vehicle_number','filling_point','seal_number','seal_bottom','curah_id','curah_name','batch_no','qty','qty_unit','attachment_path','ocr_text','pic','created_at'],
        'num'   => ['qty'],
    ],
    // Warehouse: Planning Pengambilan Curah (rencana pengambilan per tanggal).
    // pickupDate -> pickup_date ($MAP + $DATE_COLS), qty numeric.
    'WhCurahPlan' => [
        'table' => 'wh_curah_plans',
        'cols'  => ['id','curah_id','curah_name','vehicle_number','driver_name','pickup_date','qty','qty_unit','pic','created_at'],
        'num'   => ['qty'],
    ],
    // Warehouse: Planning Pengambilan Material (rencana pengambilan material per tanggal).
    // supplierName -> supplier_name, materialId/materialName -> material_id/material_name ($MAP),
    // pickupDate -> pickup_date, qty numeric; items = JSON daftar material per baris planning.
    'WhMaterialPlan' => [
        'table' => 'wh_material_plans',
        'cols'  => ['id','supplier_name','material_id','material_name','items','vehicle_number','driver_name','pickup_date','qty','qty_unit','pic','created_at'],
        'num'   => ['qty'],
        'json'  => ['items'],
    ],
];

/* ------------------------------------------------------------
 * Helper
 * ------------------------------------------------------------ */
function fail($msg, int $code = 400): void {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}
function respond(array $data): void {
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
/** Pesan ramah untuk kode error MySQL (dipakai handler exception global). */
function dbErrorText(int $code): string
{
    switch ($code) {
        case 1146: return 'Tabel data belum dibuat di database. Hubungi admin.';
        case 1142: return 'Akun database tidak punya izin untuk operasi ini.';
        case 1062: return 'Data dengan kode yang sama sudah ada.';
        case 1406: return 'Data terlalu panjang untuk salah satu kolom.';
        case 2002:
        case 2003: return 'Database tidak dapat dihubungi. Coba beberapa saat lagi.';
        default:   return 'Gagal mengakses database (kode ' . $code . ').';
    }
}

// Semua op API membalas JSON; exception MySQL yang tak tertangkap dulu berakhir
// sebagai HTTP 500 berisi HTML, sehingga klien hanya bisa menampilkan pesan generik.
set_exception_handler(function (Throwable $e): void {
    error_log('api.php: ' . $e->getMessage());
    $code = (int)$e->getCode();
    $msg  = ($e instanceof mysqli_sql_exception && $code) ? dbErrorText($code) : 'Terjadi kesalahan di server. Coba lagi.';
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => $msg, 'code' => $code], JSON_UNESCAPED_UNICODE);
});

function isoToDatetime(?string $v): ?string {
    if ($v === null || $v === '') return null;
    if (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', $v)) {
        return substr(str_replace('T', ' ', $v), 0, 19);
    }
    return $v;
}
function isoToDate(?string $v): ?string {
    if ($v === null || $v === '') return null;
    return substr($v, 0, 10);
}

/** Deteksi bcrypt/argon ($2y$, $2a$, $argon2) */
function isPasswordHash(string $v): bool {
    return str_starts_with($v, '$2y$') || str_starts_with($v, '$2a$') || str_starts_with($v, '$argon2');
}

/**
 * Kebijakan password: minimal 8 karakter, maksimal 72 byte (batas bcrypt),
 * bukan password umum, tidak mengandung username, serta wajib huruf + angka.
 * Dipakai saat ganti password & saat admin menyimpan password user baru.
 */
function assertStrongPassword(string $plain, string $username = ''): void {
    $len = strlen($plain);
    if ($len < 8)  fail('Password minimal 8 karakter.');
    if ($len > 72) fail('Password maksimal 72 karakter.');
    $low = strtolower($plain);
    $common = [
        '12345678','123456789','1234567890','password','password1','password123',
        'qwerty123','qwertyuiop','admin123','admin1234','administrator','iloveyou',
        'welcome1','letmein1','abc12345','kaizen123','kaizen2026','pertamina',
        '12341234','11223344','1q2w3e4r','sayang123','indonesia',
    ];
    if (in_array($low, $common, true)) {
        fail('Password terlalu umum. Gunakan kombinasi huruf, angka, dan simbol.');
    }
    if ($username !== '' && strpos($low, strtolower($username)) !== false) {
        fail('Password tidak boleh mengandung username.');
    }
    if (!preg_match('/[A-Za-z]/', $plain) || !preg_match('/\d/', $plain)) {
        fail('Password harus mengandung huruf dan angka.');
    }
}

/* ------------------------------------------------------------
 * Rate limit login (file JSON, dilindungi folder tools/)
 * ------------------------------------------------------------ */
/** IP klien untuk rate limit login. Saat lewat tunnel cloudflared (loopback),
 *  pakai CF-Connecting-IP yang diisi Cloudflare; header ini TIDAK dipercaya
 *  bila request datang langsung (bukan loopback) agar tidak bisa dipalsukan. */
function clientIp(): string
{
    $remote = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    if (in_array($remote, ['127.0.0.1', '::1'], true) && !empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $cf = trim((string)$_SERVER['HTTP_CF_CONNECTING_IP']);
        if (filter_var($cf, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
            return $cf;
        }
    }
    return $remote;
}

function loginRateKey(string $username): string
{
    $key = function_exists('mb_strtolower')
        ? mb_strtolower(trim($username), 'UTF-8')
        : strtolower(trim($username));
    return hash('sha256', $key);
}

function loginAttemptsOpen()
{
    $dir = dirname(LOGIN_ATTEMPT_FILE);
    if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
        return false;
    }
    $fh = @fopen(LOGIN_ATTEMPT_FILE, 'c+');
    return $fh ?: false;
}

function loginAttemptsRead($fh): array
{
    rewind($fh);
    $raw = stream_get_contents($fh);
    $rows = json_decode($raw ?: '[]', true);
    if (!is_array($rows)) {
        return [];
    }
    $now = time();
    $clean = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }
        $t  = (int)($row['t'] ?? 0);
        $u  = (string)($row['u'] ?? '');
        $ip = (string)($row['i'] ?? '');
        if ($t < $now - LOGIN_ATTEMPT_MAX_AGE || $u === '' || $ip === '') {
            continue;
        }
        $clean[] = ['u' => $u, 'i' => $ip, 't' => $t];
    }
    return $clean;
}

function loginAttemptsWrite($fh, array $rows): bool
{
    if (count($rows) > LOGIN_ATTEMPT_MAX_ROWS) {
        usort($rows, static fn(array $a, array $b): int => $b['t'] <=> $a['t']);
        $rows = array_slice($rows, 0, LOGIN_ATTEMPT_MAX_ROWS);
    }
    $json = json_encode($rows, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false || !rewind($fh) || !ftruncate($fh, 0)) {
        return false;
    }
    $written = fwrite($fh, $json);
    if ($written === false || $written !== strlen($json)) {
        return false;
    }
    fflush($fh);
    return true;
}

function loginAttemptStats(array $rows, string $field, string $value): array
{
    $now    = time();
    $cutoff = $now - LOGIN_WINDOW_SECONDS;
    $count  = 0;
    $oldest = null;
    foreach ($rows as $row) {
        if ($row['t'] < $cutoff || $row[$field] !== $value) {
            continue;
        }
        $count++;
        if ($oldest === null || $row['t'] < $oldest) {
            $oldest = $row['t'];
        }
    }
    $retry = $oldest === null ? 1 : max(1, LOGIN_WINDOW_SECONDS - ($now - $oldest));
    return ['count' => $count, 'retry' => $retry];
}

function loginRateLimit(string $userHash, string $ip): array
{
    $fh = loginAttemptsOpen();
    if (!$fh) {
        fail('Layanan login sementara tidak tersedia.', 500);
    }
    if (!flock($fh, LOCK_SH)) {
        fclose($fh);
        fail('Layanan login sementara tidak tersedia.', 500);
    }
    $rows = loginAttemptsRead($fh);
    flock($fh, LOCK_UN);
    fclose($fh);

    $byIp   = loginAttemptStats($rows, 'i', $ip);
    $byUser = loginAttemptStats($rows, 'u', $userHash);
    return [
        'limited' => $byIp['count'] >= LOGIN_MAX_PER_IP || $byUser['count'] >= LOGIN_MAX_PER_ACCOUNT,
        'retry'   => max($byIp['retry'], $byUser['retry']),
    ];
}

function loginRecordFailure(string $userHash, string $ip): void
{
    $fh = loginAttemptsOpen();
    if (!$fh) {
        fail('Layanan login sementara tidak tersedia.', 500);
    }
    if (!flock($fh, LOCK_EX)) {
        fclose($fh);
        fail('Layanan login sementara tidak tersedia.', 500);
    }
    $rows = loginAttemptsRead($fh);
    $rows[] = ['u' => $userHash, 'i' => $ip, 't' => time()];
    $ok = loginAttemptsWrite($fh, $rows);
    flock($fh, LOCK_UN);
    fclose($fh);
    if (!$ok) {
        fail('Layanan login sementara tidak tersedia.', 500);
    }
}

function loginClearFailures(string $userHash, string $ip): void
{
    $fh = loginAttemptsOpen();
    if (!$fh) {
        return;
    }
    if (!flock($fh, LOCK_EX)) {
        fclose($fh);
        return;
    }
    $rows = loginAttemptsRead($fh);
    $kept = [];
    foreach ($rows as $row) {
        if ($row['u'] === $userHash && $row['i'] === $ip) {
            continue;
        }
        $kept[] = $row;
    }
    if (count($kept) !== count($rows)) {
        loginAttemptsWrite($fh, $kept);
    }
    flock($fh, LOCK_UN);
    fclose($fh);
}

function failRateLimited(int $retry): void
{
    $retry = max(1, min(LOGIN_WINDOW_SECONDS, $retry));
    $wait  = $retry >= 60 ? (int)ceil($retry / 60) . ' menit' : $retry . ' detik';
    http_response_code(429);
    header('Retry-After: ' . $retry);
    echo json_encode([
        'ok'         => false,
        'error'      => 'Terlalu banyak percobaan login. Coba lagi dalam ' . $wait . '.',
        'code'       => 'LOGIN_RATE_LIMITED',
        'retryAfter' => $retry,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

/** Simpan data-URL base64 -> file di uploads/, kembalikan path web (atau nilai asli bila bukan data-URL) */
function storeBase64ToUploads($value, string $tablePrefix, string $fieldCol, array $IMG_EXTS, array $DOC_EXTS): ?string {
    if ($value === null) return null;
    $str = (string)$value;
    if ($str === '') return null;                       // kosong -> NULL
    if (preg_match('#^/kaizen/uploads/[A-Za-z0-9._-]+$#', $str)) return $str;   // path round-trip edit
    if (preg_match('#^/kaizen/assets/ttd/[A-Za-z0-9._-]+$#', $str)) {          // master TTD tetap QC Lab
        if (!is_file(__DIR__ . '/assets/ttd/' . basename($str))) {
            fail('Berkas tanda tangan master tidak ditemukan.', 400);
        }
        return $str;
    }
    if (!preg_match('#^data:([a-z0-9/+.-]+);base64,(.+)$#is', $str, $m)) {
        // Nilai bebas (mis. " onerror=...) tidak boleh masuk kolom gambar/berkas
        fail('Nilai berkas tidak valid: hanya data-URL atau path /kaizen/uploads/ yang diizinkan.', 400);
    }

    $mime   = strtolower($m[1]);
    $data   = base64_decode($m[2]);
    if ($data === false || strlen($data) < 64) return null;
    if (strlen($data) > MAX_UPLOAD_BYTES) {
        fail('Ukuran foto/berkas melebihi batas 6MB setelah dikompresi. Hapus foto lain atau perkecil.', 413);
    }
    // ekstensi = jenis file aman
    $map = [
        'image/jpeg' => 'jpg', 'image/pjpeg' => 'jpg', 'image/jpg' => 'jpg',
        'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif',
        'application/pdf' => 'pdf',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.ms-excel' => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'text/plain' => 'txt',
    ];
    $ext = $map[$mime] ?? null;
    if ($ext === null || (!in_array($ext, $IMG_EXTS, true) && !in_array($ext, $DOC_EXTS, true))) {
        fail('Tipe berkas tidak diizinkan: ' . $mime, 415);
    }
    // Pastikan isi benar-benar gambar, bukan HTML/JS yang menyamar sebagai .jpg
    if (str_starts_with($mime, 'image/') && @getimagesizefromstring($data) === false) {
        fail('Isi berkas bukan gambar yang valid.', 415);
    }
    $name = strtolower($tablePrefix) . '-' . $fieldCol . '-' . bin2hex(random_bytes(4)) . '-' . time() . '.' . $ext;
    if (file_put_contents(UPLOAD_DIR . DIRECTORY_SEPARATOR . $name, $data) === false) {
        fail('Gagal menyimpan berkas.', 500);
    }
    return UPLOAD_WEB . '/' . $name;
}

/* ------------------------------------------------------------
 * FOTO PROFIL: validasi ketat + pembersihan struktur berkas.
 * Hanya JPEG/PNG/WebP yang lolos; metadata (EXIF/XMP/komentar),
 * chunk teks, dan byte tambahan di luar gambar dibuang. Server
 * menulis nama acak dengan mode 'xb' sehingga tidak pernah
 * menimpa berkas milik user lain.
 * ------------------------------------------------------------ */
function sanitizeJpegProfileBytes(string $bytes): ?string {
    $len = strlen($bytes);
    if ($len < 4 || substr($bytes, 0, 2) !== "\xFF\xD8") return null;
    $out = "\xFF\xD8";
    $pos = 2;
    $seenSof = false;
    $seenSos = false;
    $seenEoi = false;
    $sofMarkers = [0xC0,0xC1,0xC2,0xC3,0xC5,0xC6,0xC7,0xC9,0xCA,0xCB,0xCD,0xCE,0xCF];
    while ($pos < $len) {
        if (ord($bytes[$pos]) !== 0xFF) return null;
        while ($pos < $len && ord($bytes[$pos]) === 0xFF) $pos++;
        if ($pos >= $len) return null;
        $marker = ord($bytes[$pos]);
        $pos++;
        if ($marker === 0x00 || $marker === 0xD8 || $marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) return null;
        if ($marker === 0xD9) {
            $out .= "\xFF\xD9";
            $seenEoi = true;
            break;
        }
        if ($pos + 2 > $len) return null;
        $seglen = (ord($bytes[$pos]) << 8) | ord($bytes[$pos + 1]);
        if ($seglen < 2 || $pos + $seglen > $len) return null;
        $seg = substr($bytes, $pos, $seglen);
        $pos += $seglen;

        // Buang semua APPn (EXIF/XMP/ICC) dan komentar; tolak segmen tak dikenal.
        if (($marker >= 0xE0 && $marker <= 0xEF) || $marker === 0xFE) continue;
        $isSos = ($marker === 0xDA);
        $allowed = $isSos || in_array($marker, [0xDB, 0xC4, 0xDD, 0xDC, 0xCC], true) || in_array($marker, $sofMarkers, true);
        if (!$allowed) return null;
        if (in_array($marker, $sofMarkers, true)) $seenSof = true;
        if ($isSos) $seenSos = true;
        $out .= "\xFF" . chr($marker) . $seg;
        if ($isSos) {
            while ($pos < $len) {
                $ff = strpos($bytes, "\xFF", $pos);
                if ($ff === false) return null;
                $out .= substr($bytes, $pos, $ff - $pos);
                $q = $ff + 1;
                while ($q < $len && ord($bytes[$q]) === 0xFF) $q++;
                if ($q >= $len) return null;
                $next = ord($bytes[$q]);
                if ($next === 0x00) {
                    $out .= "\xFF\x00";
                    $pos = $q + 1;
                    continue;
                }
                if ($next >= 0xD0 && $next <= 0xD7) {
                    $out .= "\xFF" . chr($next);
                    $pos = $q + 1;
                    continue;
                }
                $pos = $ff;
                break;
            }
        }
    }
    if (!$seenEoi || !$seenSof || !$seenSos) return null;
    $info = @getimagesizefromstring($out);
    if ($info === false || ($info[2] ?? 0) !== IMAGETYPE_JPEG) return null;
    return $out;
}

function sanitizePngProfileBytes(string $bytes): ?string {
    $sig = "\x89PNG\r\n\x1a\n";
    $len = strlen($bytes);
    if ($len < 33 || substr($bytes, 0, 8) !== $sig) return null;
    $out = $sig;
    $pos = 8;
    $seenIhdr = false;
    $seenPlte = false;
    $seenTrns = false;
    $seenIdat = false;
    $idatDone = false;
    $seenIend = false;
    $colorType = -1;
    while ($pos + 12 <= $len) {
        $clen = unpack('N', substr($bytes, $pos, 4))[1];
        $type = substr($bytes, $pos + 4, 4);
        if (!preg_match('/^[A-Za-z]{4}$/', $type)) return null;
        if ($clen > $len - $pos - 12) return null;
        $data = substr($bytes, $pos + 8, $clen);
        $crcStored = substr($bytes, $pos + 8 + $clen, 4);
        $crcCalc = hash('crc32b', $type . $data, true);
        if (!hash_equals($crcCalc, $crcStored)) return null;
        $pos += 12 + $clen;

        if (!$seenIhdr) {
            if ($type !== 'IHDR' || $clen !== 13) return null;
            $ihdr = unpack('Nw/Nh/Cdepth/Ccolor/Ccomp/Cfilter/Cinter', $data);
            if ($ihdr['w'] < 1 || $ihdr['h'] < 1) return null;
            if ($ihdr['w'] > PROFILE_PHOTO_MAX_SIDE || $ihdr['h'] > PROFILE_PHOTO_MAX_SIDE
                || ($ihdr['w'] * $ihdr['h']) > PROFILE_PHOTO_MAX_PIXELS) return null;
            if (!in_array($ihdr['depth'], [1,2,4,8,16], true)) return null;
            if (!in_array($ihdr['color'], [0,2,3,4,6], true)) return null;
            if ($ihdr['comp'] !== 0 || $ihdr['filter'] !== 0 || !in_array($ihdr['inter'], [0,1], true)) return null;
            $colorType = $ihdr['color'];
            $seenIhdr = true;
            $out .= pack('N', $clen) . $type . $data . $crcCalc;
            continue;
        }
        if ($type === 'IEND') {
            if ($clen !== 0 || !$seenIdat) return null;
            $out .= pack('N', 0) . 'IEND' . hash('crc32b', 'IEND', true);
            $seenIend = true;
            break; // byte setelah IEND dibuang
        }
        if ($type === 'IDAT') {
            if ($idatDone) return null;
            if ($colorType === 3 && !$seenPlte) return null;
            $seenIdat = true;
        } else {
            if ($seenIdat) $idatDone = true;
            if ($type === 'PLTE') {
                if ($seenIdat || $seenPlte || $seenTrns || $clen === 0 || $clen > 768 || $clen % 3 !== 0) return null;
                $seenPlte = true;
            } elseif ($type === 'tRNS') {
                if ($seenIdat || $seenTrns) return null;
                $seenTrns = true;
            } elseif (ord($type[0]) >= 65 && ord($type[0]) <= 90) {
                return null; // chunk critical tak dikenal ditolak
            } else {
                continue; // chunk ancillary (teks/EXIF/waktu/dll) dibuang
            }
        }
        $out .= pack('N', $clen) . $type . $data . $crcCalc;
    }
    if (!$seenIhdr || !$seenIdat || !$seenIend) return null;
    $info = @getimagesizefromstring($out);
    if ($info === false || ($info[2] ?? 0) !== IMAGETYPE_PNG) return null;
    return $out;
}

function sanitizeWebpProfileBytes(string $bytes): ?string {
    $len = strlen($bytes);
    if ($len < 20 || substr($bytes, 0, 4) !== 'RIFF' || substr($bytes, 8, 4) !== 'WEBP') return null;
    $riffSize = unpack('V', substr($bytes, 4, 4))[1];
    if ($riffSize < 12 || $riffSize + 8 > $len) return null;
    $end = $riffSize + 8;
    $pos = 12;
    $chunks = [];
    $seenVp8x = false;
    $seenVp8 = false;
    $seenVp8l = false;
    $seenAlph = false;
    while ($pos + 8 <= $end) {
        $fourcc = substr($bytes, $pos, 4);
        $clen = unpack('V', substr($bytes, $pos + 4, 4))[1];
        $dataStart = $pos + 8;
        if ($clen > $end - $dataStart) return null;
        $data = substr($bytes, $dataStart, $clen);
        $pos = $dataStart + $clen + ($clen & 1);
        if ($pos > $end) return null;
        if (!preg_match('/^[A-Za-z0-9 ]{4}$/', $fourcc)) return null;
        if ($fourcc === 'VP8X') {
            if ($seenVp8x || !empty($chunks) || $clen !== 10) return null;
            $flags = ord($data[0]);
            if ($flags & 0x02) return null; // animasi ditolak
            $data = chr($flags & 0x10) . substr($data, 1); // bersihkan flag ICC/EXIF/XMP
            $chunks[] = ['VP8X', $data];
            $seenVp8x = true;
        } elseif ($fourcc === 'VP8 ' || $fourcc === 'VP8L') {
            if ($seenVp8 || $seenVp8l) return null;
            if (!$seenVp8x && !empty($chunks)) return null;
            if ($fourcc === 'VP8 ') $seenVp8 = true; else $seenVp8l = true;
            $chunks[] = [$fourcc, $data];
        } elseif ($fourcc === 'ALPH') {
            if (!$seenVp8x || $seenVp8 || $seenVp8l || $seenAlph) return null;
            $seenAlph = true;
            $chunks[] = ['ALPH', $data];
        } else {
            continue; // EXIF/XMP/ICCP/chunk lain dibuang
        }
    }
    if (!($seenVp8 || $seenVp8l) || !$chunks) return null;
    $body = 'WEBP';
    foreach ($chunks as $ch) {
        $data = $ch[1];
        $body .= $ch[0] . pack('V', strlen($data)) . $data . ((strlen($data) & 1) ? "\x00" : '');
    }
    $out = 'RIFF' . pack('V', strlen($body)) . $body;
    $info = @getimagesizefromstring($out);
    if ($info === false || ($info[2] ?? 0) !== IMAGETYPE_WEBP) return null;
    return $out;
}

/** Validasi + bersihkan foto profil dari data-URL; hasil: ['bytes'=>..., 'ext'=>...] */
function sanitizeProfilePhotoDataUrl(string $raw): array {
    if (strlen($raw) > 8 * 1024 * 1024) fail('Ukuran foto terlalu besar (maks. 6MB setelah dikompresi).', 413);
    if (!preg_match('#^data:image/(jpeg|jpg|pjpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#i', $raw, $m)) {
        fail('Format foto tidak valid: gunakan gambar JPG, PNG, atau WebP.', 400);
    }
    $declared = strtolower($m[1]);
    $bytes = base64_decode($m[2], true);
    if ($bytes === false || strlen($bytes) < 64) fail('Foto tidak valid atau rusak.', 400);
    if (strlen($bytes) > MAX_UPLOAD_BYTES) fail('Ukuran foto melebihi batas 6MB setelah dikompresi.', 413);

    $info = @getimagesizefromstring($bytes);
    if ($info === false || empty($info[0]) || empty($info[1])) fail('Isi foto bukan gambar yang valid.', 400);
    $fmtMap = [
        IMAGETYPE_JPEG => ['jpeg', 'jpg', ['jpeg','jpg','pjpeg']],
        IMAGETYPE_PNG  => ['png',  'png', ['png']],
        IMAGETYPE_WEBP => ['webp', 'webp', ['webp']],
    ];
    if (!isset($fmtMap[$info[2]])) fail('Tipe foto tidak diizinkan: gunakan JPG, PNG, atau WebP.', 415);
    [$fmt, $ext, $declNames] = $fmtMap[$info[2]];
    if (!in_array($declared, $declNames, true)) fail('Jenis foto tidak sesuai dengan isinya.', 400);

    if (function_exists('finfo_open')) {
        $fi = @finfo_open(FILEINFO_MIME_TYPE);
        if ($fi) {
            $mime = @finfo_buffer($fi, $bytes);
            @finfo_close($fi);
            $expect = ['jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$fmt];
            if ($mime !== $expect) fail('Isi foto bukan gambar yang valid.', 400);
        }
    }

    $w = (int)$info[0];
    $h = (int)$info[1];
    if ($w < 1 || $h < 1 || $w > PROFILE_PHOTO_MAX_SIDE || $h > PROFILE_PHOTO_MAX_SIDE || ($w * $h) > PROFILE_PHOTO_MAX_PIXELS) {
        fail('Dimensi foto terlalu besar (maks. ' . PROFILE_PHOTO_MAX_SIDE . ' x ' . PROFILE_PHOTO_MAX_SIDE . ' piksel).', 400);
    }

    if ($fmt === 'jpeg') $clean = sanitizeJpegProfileBytes($bytes);
    elseif ($fmt === 'png') $clean = sanitizePngProfileBytes($bytes);
    else $clean = sanitizeWebpProfileBytes($bytes);
    if ($clean === null) fail('Struktur foto tidak valid atau berisi data tambahan yang berbahaya.', 400);

    $cleanInfo = @getimagesizefromstring($clean);
    if ($cleanInfo === false || ($cleanInfo[2] ?? 0) !== $info[2]) fail('Foto tidak valid atau rusak.', 400);
    return ['bytes' => $clean, 'ext' => $ext];
}

/** Tulis berkas profil baru secara eksklusif (tidak pernah menimpa berkas lain) */
function writeNewProfilePhotoFile(string $bytes, string $ext): string {
    $name = PROFILE_PHOTO_PREFIX . bin2hex(random_bytes(8)) . '-' . time() . '.' . $ext;
    $path = UPLOAD_DIR . DIRECTORY_SEPARATOR . $name;
    $fp = @fopen($path, 'xb');
    if ($fp === false) fail('Gagal menyimpan foto profil.', 500);
    $written = @fwrite($fp, $bytes);
    $ok = ($written === strlen($bytes)) && @fflush($fp);
    @fclose($fp);
    if (!$ok) {
        @unlink($path);
        fail('Gagal menyimpan foto profil.', 500);
    }
    @chmod($path, 0644);
    return UPLOAD_WEB . '/' . $name;
}

/** Simpan foto profil dari data-URL (atau path round-trip saat admin edit user) */
function storeProfilePhotoValue($value, bool $allowExistingPath): ?string {
    if ($value === null) return null;
    if (!is_string($value)) fail('Data foto tidak valid.', 400);
    $v = trim($value);
    if ($v === '') return null;
    if (preg_match('#^/kaizen/uploads/users-photo-[A-Za-z0-9_-]+\.(jpg|png|webp)$#', $v)) {
        if (!$allowExistingPath) fail('Format foto tidak valid: gunakan gambar JPG, PNG, atau WebP.', 400);
        if (!is_file(UPLOAD_DIR . DIRECTORY_SEPARATOR . basename($v))) {
            fail('Foto profil lama tidak ditemukan. Pilih ulang foto.', 400);
        }
        return $v;
    }
    if (!preg_match('#^data:image/#i', $v)) {
        fail('Format foto tidak valid: gunakan gambar JPG, PNG, atau WebP.', 400);
    }
    $clean = sanitizeProfilePhotoDataUrl($v);
    return writeNewProfilePhotoFile($clean['bytes'], $clean['ext']);
}

/**
 * Normalisasi harga (Rp): kosong -> null, angka >= 0 -> float (maks 2 desimal),
 * tidak valid -> false. Menerima format Indonesia seperti "Rp 12.500,50".
 */
function normalizePriceValue($value) {
    if ($value === null) return null;
    if (is_int($value) || is_float($value)) {
        $num = (float)$value;
    } else {
        $s = trim((string)$value);
        if ($s === '') return null;
        $s = preg_replace('/^\s*Rp\.?\s*/i', '', $s) ?? $s;
        $s = preg_replace('/\s+/', '', $s) ?? $s;
        if (strpos($s, ',') !== false && strpos($s, '.') !== false) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } elseif (strpos($s, ',') !== false) {
            $s = preg_match('/,\d{1,2}$/', $s) ? str_replace(',', '.', $s) : str_replace(',', '', $s);
        } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $s)) {
            $s = str_replace('.', '', $s);
        }
        $s = preg_replace('/[^0-9.\-]/', '', $s) ?? '';
        if ($s === '' || !is_numeric($s)) return false;
        $num = (float)$s;
    }
    if (!is_finite($num) || $num < 0 || $num > 9999999999999.99) return false;
    return round($num, 2);
}

/**
 * Status master data (Produk/Supplier/Curah/Material): hanya 'Aktif' atau 'Tidak Aktif'.
 * Nilai kosong (termasuk data lama tanpa status) -> 'Aktif'. $strict = true menolak nilai lain.
 */
function normalizeMasterStatus($value, bool $strict = false): string {
    if ($value !== null && !is_scalar($value)) {
        if ($strict) fail('Status tidak valid. Pilih Aktif atau Tidak Aktif.', 400);
        return 'Aktif';
    }
    $s = strtolower(trim(preg_replace('/\s+/u', ' ', (string)($value ?? '')) ?? ''));
    if ($s === '' || $s === 'aktif' || $s === 'active') return 'Aktif';
    if (in_array($s, ['tidak aktif', 'tidakaktif', 'non aktif', 'nonaktif', 'non-aktif', 'inactive'], true)) return 'Tidak Aktif';
    if ($strict) fail('Status tidak valid. Pilih Aktif atau Tidak Aktif.', 400);
    return 'Aktif';
}

/** record app (camelCase) -> [kolom => nilai], termasuk konversi upload */
function recordToColumns(array $record, array $cfg, string $sheetKey): array {
    global $DB, $MAP, $DATETIME_COLS, $DATE_COLS, $FILE_IMAGE_COLS, $FILE_DOC_COLS, $IMG_EXTS, $DOC_EXTS;
    $data = [];
    foreach ($record as $key => $value) {
        $col = $MAP[$key] ?? $key;
        if (!in_array($col, $cfg['cols'], true)) continue;

        if (isset($cfg['json']) && in_array($col, $cfg['json'], true)) {
            $data[$col] = is_array($value)
                ? json_encode(array_values($value), JSON_UNESCAPED_UNICODE)
                : (trim((string)$value) !== '' ? json_encode(array_values((array)json_decode((string)$value, true) ?: explode(',', (string)$value)), JSON_UNESCAPED_UNICODE) : null);
            continue;
        }
        if ($col === 'price') {
            $price = normalizePriceValue($value);
            if ($price === false) fail('Harga tidak valid: harus berupa angka 0 atau lebih.', 400);
            $data[$col] = $price;
            continue;
        }
        if ($col === 'status' && in_array($sheetKey, ['Products', 'Customers', 'Suppliers', 'Curahs'], true)) {
            $data[$col] = normalizeMasterStatus($value, true);
            continue;
        }
        if ($col === 'divisi_pic' && $sheetKey === 'Tickets') {
            $div = trim((string)$value);
            if ($div === '') { $data[$col] = null; continue; }
            if (strcasecmp($div, 'Warehmouse') === 0) $div = 'Warehouse';
            $allowedDivisi = ['Produksi', 'Quality', 'Warehouse', 'Delivery', 'Procurement', 'System', 'HR LGA', 'Maintenance', 'Marketing'];
            $matchDivisi = null;
            foreach ($allowedDivisi as $optDivisi) {
                if (strcasecmp($optDivisi, $div) === 0) { $matchDivisi = $optDivisi; break; }
            }
            if ($matchDivisi === null) {
                // Data lama di luar daftar: izinkan hanya bila nilainya sama dengan yang sudah tersimpan (dipertahankan saat edit)
                $ridLama = (string)($record['id'] ?? '');
                $legacySama = false;
                if ($ridLama !== '' && preg_match('/^[A-Za-z0-9._:-]{1,64}$/', $ridLama)) {
                    $stLama = $DB->prepare('SELECT divisi_pic FROM tickets WHERE id = ? LIMIT 1');
                    if ($stLama) {
                        $stLama->bind_param('s', $ridLama);
                        $stLama->execute();
                        $resLama = $stLama->get_result();
                        if ($resLama && ($rwLama = $resLama->fetch_assoc())) {
                            $legacySama = (string)($rwLama['divisi_pic'] ?? '') === $div;
                        }
                        $stLama->close();
                    }
                }
                if (!$legacySama) fail('Divisi PIC tidak valid. Pilih dari daftar yang tersedia.', 400);
                $matchDivisi = $div;
            }
            $data[$col] = $matchDivisi;
            continue;
        }
        if (isset($cfg['num']) && in_array($col, $cfg['num'], true)) {
            $data[$col] = ($value === null || trim((string)$value) === '')
                ? null
                : ( $col === 'login_count' ? (int) $value : (float) str_replace(',', '', (string)$value) );
            continue;
        }
        if ($col === 'password') {
            // Placeholder "__HASHED__" ataupun hash yang berkeliling (edit user tanpa ganti password) -> skip, JANGAN di-hash ulang.
            if (is_string($value) && (isPasswordHash($value) || $value === '__HASHED__')) continue;
            // Password kosong -> skip (jangan menimpa password lama)
            if ($value === '' || $value === null) continue;
            // Password baru -> wajib kuat, baru di-hash bcrypt
            assertStrongPassword((string)$value, (string)($data['username'] ?? ''));
            $data[$col] = password_hash((string)$value, PASSWORD_DEFAULT);
            continue;
        }
        if ($col === 'file_url') {
            // Cegah javascript:/data:text/html masuk ke window.open()
            $u = trim((string)$value);
            if ($u !== '' && !preg_match('#^/kaizen/uploads/[A-Za-z0-9._-]+$#', $u) && !preg_match('#^https?://#i', $u)) {
                fail('fileUrl tidak valid', 400);
            }
            $data[$col] = $u === '' ? null : $u;
            continue;
        }
        if (in_array($col, $DATETIME_COLS, true)) { $data[$col] = isoToDatetime($value === null ? '' : (string)$value); $data[$col] = $data[$col] === '' ? null : $data[$col]; continue; }
        if (in_array($col, $DATE_COLS, true))     { $data[$col] = isoToDate($value === null ? '' : (string)$value);     $data[$col] = $data[$col] === '' ? null : $data[$col]; continue; }

        // Foto profil user: validasi + pembersihan struktur + nama berkas acak non-timpa
        if ($col === 'photo' && $sheetKey === 'Users') {
            $data[$col] = storeProfilePhotoValue($value, true);
            continue;
        }

        // Foto/berkas -> uploads/ (kolom tinggal menyimpan path)
        if (in_array($col, $FILE_IMAGE_COLS, true)) {
            $data[$col] = storeBase64ToUploads($value, $sheetKey, $col, $IMG_EXTS, $DOC_EXTS);
            continue;
        }
        if ($sheetKey === 'Documents' && in_array($col, $FILE_DOC_COLS, true)) {
            $stored = storeBase64ToUploads($value, 'doc', $col, $IMG_EXTS, $DOC_EXTS);
            if ($stored !== null) {
                $data[$col] = null;                 // DB hemat: isi berkas tinggal path
                $data['__doc_path'] = $stored;      // diletakkan nanti ke file_url
            } else {
                $data[$col] = null;
            }
            continue;
        }

        $data[$col] = ($value === '' || $value === null) ? null : $value;
    }
    // Pindahkan bomba berkas dokumen ke kolom file_url (ALWAYS: file baru)
    if (array_key_exists('__doc_path', $data)) {
        $data['file_url'] = $data['__doc_path'];
        unset($data['__doc_path']);
    }
    return $data;
}

/** Baris DB -> object camelCase untuk app */
function rowToApp(array $row, array $cfg): array {
    global $REVERSE;
    $out = [];
    foreach ($row as $col => $value) {
        $key = $REVERSE[$col] ?? $col;
        if (isset($cfg['json']) && in_array($col, $cfg['json'], true)) {
            $decoded = json_decode((string)$value, true);
            $out[$key] = is_array($decoded) ? $decoded : ($value ? preg_split('/\s*,\s*/', trim((string)$value)) : []);
            continue;
        }
        if ($col === 'password') {
            // jangan bocorkan hash ke browser: kirim penanda, bukan hash asli
            $out[$key] = is_string($value) && $value !== '' ? '__HASHED__' : '';
            continue;
        }
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $value)) {
            $out[$key] = str_replace(' ', 'T', $value);
            continue;
        }
        if ($col === 'service_cost') { $out[$key] = (string)(float)$value; continue; }
        $out[$key] = $value;
    }
    return $out;
}

function rowsToApp(mysqli_result $res, array $cfg): array {
    $list = [];
    while ($row = $res->fetch_assoc()) $list[] = rowToApp($row, $cfg);
    return $list;
}

/* ------------------------------------------------------------
 * Master Material (JSON store)
 *  - Dipakai menu Master Data > Master Material beserta impor CSV/XLSX.
 *  - Ditulis atomik lewat file sementara agar tidak terbaca setengah jadi.
 * ------------------------------------------------------------ */
function materialsRead(): array
{
    if (!is_file(MASTER_MATERIAL_FILE)) return [];
    $raw = @file_get_contents(MASTER_MATERIAL_FILE);
    $rows = json_decode($raw ?: '[]', true);
    if (!is_array($rows)) return [];
    $out = [];
    foreach ($rows as $row) {
        if (is_array($row)) {
            $row['status'] = normalizeMasterStatus($row['status'] ?? '');
            $out[] = $row;
        }
    }
    return $out;
}

function materialsWrite(array $rows): bool
{
    $dir = dirname(MASTER_MATERIAL_FILE);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) return false;
    $json = json_encode(array_values($rows), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($json === false) return false;
    $tmp = MASTER_MATERIAL_FILE . '.tmp';
    if (@file_put_contents($tmp, $json, LOCK_EX) === false) return false;
    if (@rename($tmp, MASTER_MATERIAL_FILE)) return true;
    @unlink($tmp);
    return @file_put_contents(MASTER_MATERIAL_FILE, $json, LOCK_EX) !== false;
}

function materialsText($value, int $max): string
{
    $text = trim((string)($value ?? ''));
    $text = preg_replace('/\s+/u', ' ', $text) ?? $text;
    if (function_exists('mb_substr')) return mb_substr($text, 0, $max, 'UTF-8');
    return substr($text, 0, $max);
}

function materialsPriceText($value): string
{
    $num = normalizePriceValue($value);
    if ($num === null || $num === false) return '';
    $s = number_format((float)$num, 2, '.', '');
    return rtrim(rtrim($s, '0'), '.');
}

function materialsRecord(array $rec, bool $withNewId = true): array
{
    $id = trim((string)($rec['id'] ?? ''));
    if ($id === '' || !preg_match('/^[A-Za-z0-9._:-]{1,64}$/', $id)) {
        $id = $withNewId ? ('MMT-' . date('YmdHis') . '-' . substr(hash('sha256', uniqid('', true)), 0, 6)) : '';
    }
    $createdAt = trim((string)($rec['createdAt'] ?? ''));
    if ($createdAt === '') $createdAt = date('c');
    return [
        'id'          => $id,
        'materialId'  => strtoupper(materialsText($rec['materialId'] ?? '', 64)),
        'name'        => strtoupper(materialsText($rec['name'] ?? '', 255)),
        'unit'        => strtoupper(materialsText($rec['unit'] ?? '', 32)),
        'price'       => materialsPriceText($rec['price'] ?? ($rec['harga'] ?? '')),
        'category'    => strtoupper(materialsText($rec['category'] ?? '', 128)),
        'description' => materialsText($rec['description'] ?? '', 2000),
        'status'      => normalizeMasterStatus($rec['status'] ?? ''),
        'createdAt'   => $createdAt,
    ];
}

/* ------------------------------------------------------------
 * Riwayat perubahan harga Master Produk / Material / Curah
 *  - Harga dibandingkan dalam satuan sen (integer) agar 12500 == 12500.00.
 *  - NULL berarti harga belum diisi / dikosongkan.
 *  - Entri hanya dibuat server bila harga benar-benar berubah.
 * ------------------------------------------------------------ */
function priceCents($value): ?int
{
    if ($value === null) return null;
    if (is_string($value) && trim($value) === '') return null;
    $num = normalizePriceValue($value);
    if ($num === null || $num === false) return null;
    return (int)round((float)$num * 100);
}

/** Identitas pengubah (username + nama) untuk dicatat di riwayat harga. */
function priceHistoryActor(): array
{
    static $actor = null;
    if ($actor !== null) return $actor;
    global $DB;
    $username = trim((string)($_SESSION['kaizen_username'] ?? ''));
    if ($username === '') $username = 'sistem';
    $name = $username;
    $uid = (string)($_SESSION['kaizen_user_id'] ?? '');
    if ($uid !== '' && isset($DB) && $DB instanceof mysqli) {
        try {
            $stmt = $DB->prepare('SELECT name, username FROM users WHERE id = ? LIMIT 1');
            if ($stmt) {
                $stmt->bind_param('s', $uid);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res && ($row = $res->fetch_assoc())) {
                    $nm = trim((string)($row['name'] ?? ''));
                    $un = trim((string)($row['username'] ?? ''));
                    if ($nm !== '') $name = $nm;
                    if ($username === 'sistem' && $un !== '') $username = $un;
                }
                $stmt->close();
            }
        } catch (Throwable $e) {
            // fallback: pakai username dari sesi
        }
    }
    $actor = [materialsText($username, 100) ?: 'sistem', materialsText($name, 150) ?: $username];
    return $actor;
}

function priceHistoryRowToApp(array $row): array
{
    return [
        'id'            => (string)($row['id'] ?? ''),
        'masterType'    => (string)($row['master_type'] ?? ''),
        'recordId'      => (string)($row['record_id'] ?? ''),
        'recordCode'    => (string)($row['record_code'] ?? ''),
        'recordName'    => (string)($row['record_name'] ?? ''),
        'oldPrice'      => array_key_exists('old_price', $row) && $row['old_price'] !== null ? (string)$row['old_price'] : null,
        'newPrice'      => array_key_exists('new_price', $row) && $row['new_price'] !== null ? (string)$row['new_price'] : null,
        'source'        => (string)($row['change_source'] ?? 'edit'),
        'changedBy'     => (string)($row['changed_by'] ?? ''),
        'changedByName' => (string)($row['changed_by_name'] ?? ''),
        'changedAt'     => str_replace(' ', 'T', (string)($row['changed_at'] ?? '')),
    ];
}

/** Baca riwayat harga (opsional difilter per jenis master & record), terbaru dulu. */
function priceHistoryRead(?string $type = null, ?string $recordId = null): array
{
    global $DB;
    $sql = 'SELECT * FROM `' . PRICE_HISTORY_TABLE . '`';
    $where = [];
    $params = [];
    $types = '';
    if ($type !== null) { $where[] = '`master_type` = ?'; $params[] = $type; $types .= 's'; }
    if ($recordId !== null) { $where[] = '`record_id` = ?'; $params[] = $recordId; $types .= 's'; }
    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
    $sql .= ' ORDER BY `changed_at` DESC, `id` DESC';
    try {
        $stmt = $DB->prepare($sql);
        if (!$stmt) {
            if ((int)$DB->errno === 1146) return [];   // tabel belum dimigrasi
            fail('Gagal membaca riwayat harga: ' . dbErrorText((int)$DB->errno), 500);
        }
        if ($types !== '') $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        $out = [];
        while ($res && ($row = $res->fetch_assoc())) $out[] = priceHistoryRowToApp($row);
        $stmt->close();
        return $out;
    } catch (mysqli_sql_exception $e) {
        if ((int)$e->getCode() === 1146) return [];
        fail('Gagal membaca riwayat harga: ' . dbErrorText((int)$e->getCode()), 500);
    }
    return [];
}

/** Catat satu perubahan harga bila harga lama dan baru berbeda (integer sen). */
function priceHistoryInsert(string $type, string $recordId, ?string $recordCode, ?string $recordName, $oldPrice, $newPrice, string $source = 'edit'): void
{
    if (!in_array($type, ['product', 'material', 'curah'], true)) return;
    $oldCents = priceCents($oldPrice);
    $newCents = priceCents($newPrice);
    if ($oldCents === $newCents) return;
    if (!in_array($source, ['edit', 'import'], true)) $source = 'edit';
    global $DB;
    [$actor, $actorName] = priceHistoryActor();

    $pType    = $type;
    $pRid     = substr($recordId, 0, 64);
    $pCode    = $recordCode === null ? null : materialsText($recordCode, 64);
    $pName    = $recordName === null ? null : materialsText($recordName, 255);
    $pOld     = $oldCents === null ? null : number_format($oldCents / 100, 2, '.', '');
    $pNew     = $newCents === null ? null : number_format($newCents / 100, 2, '.', '');
    $pSource  = $source;
    $pBy      = $actor;
    $pByName  = $actorName;
    // changed_at memakai NOW() MySQL (zona waktu server lokal, sama dengan kolom created_at)
    $sql = 'INSERT INTO `' . PRICE_HISTORY_TABLE . '` (`master_type`,`record_id`,`record_code`,`record_name`,`old_price`,`new_price`,`change_source`,`changed_by`,`changed_by_name`,`changed_at`) VALUES (?,?,?,?,?,?,?,?,?,NOW())';
    try {
        $stmt = $DB->prepare($sql);
    } catch (mysqli_sql_exception $e) {
        fail('Gagal menyimpan riwayat harga: ' . dbErrorText((int)$e->getCode()), 500);
    }
    if (!$stmt) fail('Gagal menyimpan riwayat harga: ' . dbErrorText((int)$DB->errno), 500);
    $stmt->bind_param('sssssssss', $pType, $pRid, $pCode, $pName, $pOld, $pNew, $pSource, $pBy, $pByName);
    try {
        $ok = $stmt->execute();
    } catch (mysqli_sql_exception $e) {
        $stmt->close();
        fail('Gagal menyimpan riwayat harga: ' . dbErrorText((int)$e->getCode()), 500);
    }
    if (!$ok) {
        $errno = (int)$stmt->errno;
        $stmt->close();
        fail('Gagal menyimpan riwayat harga: ' . dbErrorText($errno), 500);
    }
    $stmt->close();
}

/** Hapus riwayat milik satu record master (dipanggil saat record master dihapus). */
function priceHistoryDeleteRecord(string $type, string $recordId): void
{
    global $DB;
    try {
        $stmt = $DB->prepare('DELETE FROM `' . PRICE_HISTORY_TABLE . '` WHERE `master_type` = ? AND `record_id` = ?');
        if (!$stmt) {
            if ((int)$DB->errno === 1146) return;
            fail('Gagal menghapus riwayat harga: ' . dbErrorText((int)$DB->errno), 500);
        }
        $stmt->bind_param('ss', $type, $recordId);
        $stmt->execute();
        $stmt->close();
    } catch (mysqli_sql_exception $e) {
        if ((int)$e->getCode() === 1146) return;   // tabel belum dimigrasi: hapus master tetap jalan
        fail('Gagal menghapus riwayat harga: ' . dbErrorText((int)$e->getCode()), 500);
    }
}

/* ------------------------------------------------------------
 * Ambil request
 * ------------------------------------------------------------ */
/* ---- 0. Pelindung lintas-situs (CSRF mentah): ----
 *  - POST wajib Content-Type application/json (blok trik form text/plain lintas situs)
 *  - Header Origin (bila dikirim browser) harus host server ini sendiri      */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ct = strtolower($_SERVER['CONTENT_TYPE'] ?? '');
    if (strpos($ct, 'application/json') === false) fail('Content-Type harus application/json', 415);

    if (!empty($_SERVER['HTTP_ORIGIN'])) {
        $originHost = strtolower(parse_url($_SERVER['HTTP_ORIGIN'], PHP_URL_HOST) ?: '(kosong)');
        // Origin same-origin selalu boleh: host di Host header bisa IP rumah, IP kantor,
        // atau nama host — tidak bergantung pada IP yang sedang terdaftar di Windows.
        $reqHost = strtolower(parse_url('https://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST) ?: '');
        $allow = ['localhost', '127.0.0.1'];
        foreach (gethostbynamel(gethostname() ?: '') ?: [] as $ip) $allow[] = strtolower($ip);
        if (function_exists('gethostname') && gethostname()) $allow[] = strtolower(gethostname());
        if ($reqHost !== '') $allow[] = $reqHost;
        if (!in_array($originHost, array_unique(array_map('strtolower', $allow)), true)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Origin tidak diizinkan', 'code' => 'ORIGIN_FORBIDDEN'], JSON_UNESCAPED_UNICODE);
            exit;
        }
    }
}
$op = '';
$body = [];
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['op'])) {
    $op = $_GET['op'];
} else {
    $raw = file_get_contents('php://input');
    $body = json_decode($raw ?: '[]', true);
    if (!is_array($body)) fail('Body JSON tidak valid');
    if (($body['connectionTest'] ?? false) === true) respond(['ok' => true]);
    $op = $body['op'] ?? '';
}

switch ($op) {

/* ------------------------------------------------------------
 * 1. login — verifikasi bcrypt + auto-upgrade password lama
 * ------------------------------------------------------------ */
case 'login': {
    $username = trim((string)($body['username'] ?? ''));
    $password = trim((string)($body['password'] ?? ''));
    if ($username === '' || $password === '') fail('Username dan password wajib diisi');

    // Throttle dicek SEBELUM verifikasi password: percobaan berulang tidak
    // membebani bcrypt dan tidak bisa dipakai menebak username.
    $usernameKey = loginRateKey($username);
    $clientIp    = substr(clientIp(), 0, 45);
    if ($clientIp === '') $clientIp = 'unknown';
    $rate = loginRateLimit($usernameKey, $clientIp);
    if ($rate['limited']) failRateLimited($rate['retry']);

    $stmt = $DB->prepare('SELECT * FROM users WHERE username = ? LIMIT 1');
    $stmt->bind_param('s', $username);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $valid = false;
    if ($user) {
        $stored = (string)$user['password'];
        if (isPasswordHash($stored)) $valid = password_verify($password, $stored);
        else { $valid = $stored === $password; }           // password lama (plain)

        if ($valid && !isPasswordHash($stored)) {          // auto-upgrade ke bcrypt
            $u2 = $DB->prepare('UPDATE users SET password = ? WHERE id = ?');
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $u2->bind_param('ss', $hash, $user['id']);
            $u2->execute();
            $u2->close();
            $user['password'] = $hash;
        }
    }

    if (!$user || !$valid) {
        loginRecordFailure($usernameKey, $clientIp);
        fail('Username atau password salah!', 401);
    }
    if ($user['status'] !== 'Aktif') {
        loginRecordFailure($usernameKey, $clientIp);
        fail('Akun Anda sedang Non-aktif!', 403);
    }

    loginClearFailures($usernameKey, $clientIp);

    /* ---- MFA: password benar -> cek verifikasi dua langkah (OTP) ----
       Bila MFA diaktifkan utk user ini DAN perangkat belum terpercaya,
       sesi login PENUH belum dibuat: kirim kode & minta verifikasi dulu. */
    kaizenMfaCleanup($DB);
    $mfaSet = kaizenMfaSettings($DB, $user['id']);
    if (!empty($mfaSet['enabled']) && !kaizenMfaTrustedDevice($DB, $user['id'])) {
        $mfaCh = kaizenMfaChannelsFor($mfaSet);
        if (empty($mfaCh['allowed'])) {
            // MFA aktif tapi target kosong (mis. data user dihapus): jangan kunci akun,
            // lanjut login penuh & catat agar admin memperbaiki di Kelola Akun.
            kaizenMfaDebugLog('MFA aktif tapi target kosong utk user ' . $user['username'] . ' -> login tanpa OTP');
        } else {
            $mfaChannel = (string)($body['mfaChannel'] ?? '');
            if (!in_array($mfaChannel, $mfaCh['allowed'], true)) $mfaChannel = $mfaCh['default'];
            $mfaTarget = kaizenMfaTargetFor($mfaSet, $mfaChannel);
            session_regenerate_id(true);
            $_SESSION['mfa_uid']   = $user['id'];
            $_SESSION['mfa_token'] = bin2hex(random_bytes(16));
            $_SESSION['mfa_time']  = time();
            $issued = kaizenMfaIssueCode($DB, $user['id'], $mfaChannel, $mfaTarget, kaizenMfaConfig(), $user['name']);
            if (!$issued['ok']) {
                unset($_SESSION['mfa_uid'], $_SESSION['mfa_token'], $_SESSION['mfa_time']);
                fail($issued['error'], 502);
            }
            respond([
                'ok'          => true,
                'requiresMfa' => true,
                'mfaToken'    => $_SESSION['mfa_token'],
                'channel'     => $issued['channel'],
                'channels'    => $mfaCh['allowed'],
                'target'      => $issued['target'],
                'ttl'         => $issued['ttl'],
                'cooldown'    => max(5, (int)kaizenMfaConfig()['resend_cooldown_seconds']),
                'message'     => 'Kode verifikasi dikirim ke ' . $issued['target'],
            ]);
        }
    }

    session_regenerate_id(true);
    $_SESSION['kaizen_user_id'] = $user['id'];
    $_SESSION['kaizen_username'] = $user['username'];
    $_SESSION['kaizen_role'] = $user['role'];
    $_SESSION['kaizen_last'] = time();
    $_SESSION['csrf'] = bin2hex(random_bytes(16));

    // catat riwayat login (untuk grafik aktivitas login dashboard)
    $log = $DB->prepare('INSERT INTO login_log (username, full_name) VALUES (?, ?)');
    $log->bind_param('ss', $user['username'], $user['name']);
    $log->execute();
    $log->close();

    // counter login per-user dihitung server (client tidak perlu kirim saveRecord Users)
    $inc = $DB->prepare('UPDATE users SET login_count = IFNULL(login_count, 0) + 1 WHERE id = ?');
    $inc->bind_param('s', $user['id']);
    $inc->execute();
    $inc->close();
    $user['login_count'] = ($user['login_count'] ?? 0) + 1;

    unset($user['password']);
    respond([
        'ok'    => true,
        'user'  => rowToApp($user, $TABLES['Users']),
        'token' => session_id(),          // token sesi (cookie KAIZENSESSID juga)
        'csrf'  => $_SESSION['csrf'],
        'message' => 'Login berhasil',
    ]);
}

/* ------------------------------------------------------------
 * 1b. session — cek sesi aktif saat halaman dibuka ulang:
 *     bila cookie KAIZENSESSID masih valid, kirim data user
 *     (tanpa mengapungkan counter login / log aktivitas).
 * ------------------------------------------------------------ */
case 'session': {
    if (!isAuthed()) respond(['ok' => false]);
    $uid = $_SESSION['kaizen_user_id'];
    $st = $DB->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $st->bind_param('s', $uid);
    $st->execute();
    $user = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$user || $user['status'] !== 'Aktif') respond(['ok' => false]);
    unset($user['password']);
    respond([
        'ok'   => true,
        'user' => rowToApp($user, $TABLES['Users']),
        'csrf' => $_SESSION['csrf'],
    ]);
}
/* ------------------------------------------------------------
 * 2. logout
 * ------------------------------------------------------------ */
/* ------------------------------------------------------------
 * 1c. mfa_send — kirim ulang / ganti channel kode OTP
 *     (masih dalam sesi verifikasi pending, bukan sesi login)
 * ------------------------------------------------------------ */
case 'mfa_send': {
    $uid = kaizenMfaPendingUser();
    if (!$uid) fail('Sesi verifikasi tidak ditemukan / kedaluwarsa. Silakan login ulang.', 401);
    if (!hash_equals(kaizenMfaPendingToken(), (string)($body['mfaToken'] ?? ''))) fail('Token verifikasi tidak sah.', 403);

    $st = $DB->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $st->bind_param('s', $uid);
    $st->execute();
    $user = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$user || $user['status'] !== 'Aktif') {
        unset($_SESSION['mfa_uid'], $_SESSION['mfa_token'], $_SESSION['mfa_time']);
        fail('Akun tidak tersedia.', 403);
    }

    $set   = kaizenMfaSettings($DB, $uid);
    $mfaCh = kaizenMfaChannelsFor($set);
    $channel = (string)($body['channel'] ?? '');
    if (!in_array($channel, $mfaCh['allowed'], true)) $channel = $mfaCh['default'];
    $target = kaizenMfaTargetFor($set, $channel);
    if ($target === '') fail('Target pengiriman tidak tersedia. Hubungi admin.', 400);

    // Rate limit pengiriman ulang
    $cfg      = kaizenMfaConfig();
    $cooldown = max(5, (int)$cfg['resend_cooldown_seconds']);
    // Umur kode dihitung di MySQL agar tidak terpengaruh beda zona waktu PHP vs MySQL.
    $q = $DB->query(
        'SELECT channel, created_at, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS umur'
        . ' FROM mfa_codes WHERE user_id = ' . "'" . $DB->real_escape_string($uid) . "'"
        . ' ORDER BY id DESC LIMIT 1'
    );
    $last = $q ? $q->fetch_assoc() : null;
    if ($q) $q->close();
    if ($last) {
        $elapsed = (int)($last['umur'] ?? 0);
        if ($elapsed < 0) $elapsed = 0;
        // Cooldown hanya untuk channel yang sama; ganti channel boleh langsung
        // (kode lama otomatis dimatikan saat kode baru diterbitkan).
        if ($elapsed < $cooldown && (string)$last['channel'] === $channel) {
            $sisa = max(1, $cooldown - $elapsed);
            http_response_code(429);
            respond([
                'ok'         => false,
                'error'      => 'Tunggu ' . $sisa . ' detik sebelum meminta kode lagi.',
                'code'       => 'MFA_COOLDOWN',
                'retryAfter' => $sisa,
                'cooldown'   => $cooldown,
            ]);
        }
    }

    $issued = kaizenMfaIssueCode($DB, $uid, $channel, $target, $cfg, $user['name']);
    if (!$issued['ok']) fail($issued['error'], 502);
    respond([
        'ok'      => true,
        'channel' => $issued['channel'],
        'target'  => $issued['target'],
        'ttl'     => $issued['ttl'],
        'cooldown' => $cooldown,
        'message' => 'Kode baru dikirim ke ' . $issued['target'],
    ]);
}

/* ------------------------------------------------------------
 * 1d. mfa_verify — cek kode OTP; benar -> sesi login penuh
 * ------------------------------------------------------------ */
case 'mfa_verify': {
    $uid = kaizenMfaPendingUser();
    if (!$uid) fail('Sesi verifikasi tidak ditemukan / kedaluwarsa. Silakan login ulang.', 401);
    if (!hash_equals(kaizenMfaPendingToken(), (string)($body['mfaToken'] ?? ''))) fail('Token verifikasi tidak sah.', 403);

    $code = trim((string)($body['code'] ?? ''));
    if (!preg_match('/^\d{6}$/', $code)) fail('Kode harus 6 digit angka.');

    $cfg         = kaizenMfaConfig();
    $maxAttempts = max(3, (int)$cfg['max_attempts']);

    $st = $DB->prepare('SELECT * FROM mfa_codes WHERE user_id = ? AND used = 0 ORDER BY id DESC LIMIT 1');
    $st->bind_param('s', $uid);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$row) fail('Kode tidak tersedia. Silakan minta kode baru.', 400);
    if (strtotime((string)$row['expires_at']) < time()) fail('Kode sudah kedaluwarsa. Silakan minta kode baru.', 400);
    if ((int)$row['attempts'] >= $maxAttempts) fail('Percobaan melebihi batas. Silakan minta kode baru.', 429);

    if (!hash_equals((string)$row['code_hash'], hash('sha256', $code))) {
        $upd = $DB->prepare('UPDATE mfa_codes SET attempts = attempts + 1 WHERE id = ?');
        $upd->bind_param('i', $row['id']);
        $upd->execute();
        $upd->close();
        $left = $maxAttempts - ((int)$row['attempts'] + 1);
        fail('Kode salah. Sisa percobaan: ' . max(0, $left) . '.', 403);
    }

    $mark = $DB->prepare('UPDATE mfa_codes SET used = 1 WHERE id = ?');
    $mark->bind_param('i', $row['id']);
    $mark->execute();
    $mark->close();

    unset($_SESSION['mfa_uid'], $_SESSION['mfa_token'], $_SESSION['mfa_time']);

    $st = $DB->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $st->bind_param('s', $uid);
    $st->execute();
    $user = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$user || $user['status'] !== 'Aktif') fail('Akun tidak tersedia.', 403);

    // Promosikan ke sesi login penuh (identik dengan login sukses)
    session_regenerate_id(true);
    $_SESSION['kaizen_user_id'] = $user['id'];
    $_SESSION['kaizen_username'] = $user['username'];
    $_SESSION['kaizen_role']     = $user['role'];
    $_SESSION['kaizen_last']     = time();
    $_SESSION['csrf']            = bin2hex(random_bytes(16));

    $log = $DB->prepare('INSERT INTO login_log (username, full_name) VALUES (?, ?)');
    $log->bind_param('ss', $user['username'], $user['name']);
    $log->execute();
    $log->close();

    $inc = $DB->prepare('UPDATE users SET login_count = IFNULL(login_count, 0) + 1 WHERE id = ?');
    $inc->bind_param('s', $user['id']);
    $inc->execute();
    $inc->close();
    $user['login_count'] = ($user['login_count'] ?? 0) + 1;

    // "Ingat perangkat ini" -> cookie KAIZENMFA 30 hari (login berikutnya tanpa OTP)
    if (!empty($body['remember'])) kaizenMfaRememberDevice($DB, $user['id']);

    unset($user['password']);
    respond([
        'ok'    => true,
        'user'  => rowToApp($user, $TABLES['Users']),
        'token' => session_id(),
        'csrf'  => $_SESSION['csrf'],
        'message' => 'Verifikasi berhasil',
    ]);
}

/* ------------------------------------------------------------
 * 1e. mfa_cancel — batalkan layar OTP, kembali ke form login
 * ------------------------------------------------------------ */
case 'mfa_cancel': {
    if (kaizenMfaPendingUser()) unset($_SESSION['mfa_uid'], $_SESSION['mfa_token'], $_SESSION['mfa_time']);
    respond(['ok' => true]);
}

/* ------------------------------------------------------------
 * 1f. mfa_get / mfa_list / mfa_save — pengaturan MFA per-user
 *     (butuh sesi; admin & superadmin; admin tidak boleh mengatur
 *      akun superadmin, mengikuti pola reset password)
 * ------------------------------------------------------------ */
case 'mfa_get': {
    requireAuth();
    if (!in_array($_SESSION['kaizen_role'] ?? '', ['superadmin', 'admin'], true)) fail('Tidak diizinkan.', 403);
    $uid = (string)($body['userId'] ?? '');
    if ($uid === '') fail('userId wajib diisi');
    $st = $DB->prepare('SELECT role FROM users WHERE id = ? LIMIT 1');
    $st->bind_param('s', $uid);
    $st->execute();
    $u = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$u) fail('User tidak ditemukan', 404);
    if (($_SESSION['kaizen_role'] ?? '') === 'admin' && $u['role'] === 'superadmin') fail('Admin tidak boleh mengatur MFA akun Superadmin.', 403);
    respond(['ok' => true, 'settings' => kaizenMfaSettings($DB, $uid)]);
}

case 'mfa_list': {
    requireAuth();
    if (!in_array($_SESSION['kaizen_role'] ?? '', ['superadmin', 'admin'], true)) fail('Tidak diizinkan.', 403);
    $map = [];
    $res = $DB->query('SELECT user_id, enabled, channel FROM mfa_settings');
    if ($res) { while ($r = $res->fetch_assoc()) $map[$r['user_id']] = ['enabled' => (int)$r['enabled'], 'channel' => $r['channel']]; $res->close(); }
    respond(['ok' => true, 'map' => $map]);
}

case 'mfa_save': {
    requireAuth();
    if (!in_array($_SESSION['kaizen_role'] ?? '', ['superadmin', 'admin'], true)) fail('Tidak diizinkan.', 403);
    $uid     = (string)($body['userId'] ?? '');
    $enabled = !empty($body['enabled']) ? 1 : 0;
    $channel = (string)($body['channel'] ?? 'both');
    if (!in_array($channel, ['email', 'whatsapp', 'both'], true)) $channel = 'both';
    $email   = trim((string)($body['email'] ?? ''));
    $wa      = trim((string)($body['whatsapp'] ?? ''));
    if ($uid === '') fail('userId wajib diisi');

    $st = $DB->prepare('SELECT id, role, name FROM users WHERE id = ? LIMIT 1');
    $st->bind_param('s', $uid);
    $st->execute();
    $u = $st->get_result()->fetch_assoc();
    $st->close();
    if (!$u) fail('User tidak ditemukan', 404);
    if (($_SESSION['kaizen_role'] ?? '') === 'admin' && $u['role'] === 'superadmin') fail('Admin tidak boleh mengatur MFA akun Superadmin.', 403);

    $waNorm = $wa !== '' ? kaizenMfaNormalizePhone($wa) : '';
    if ($wa !== '' && $waNorm === '') fail('Nomor WhatsApp tidak valid. Contoh: 0812xxxx atau 62812xxxx.');
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Alamat email tidak valid.');

    if ($enabled) {
        $pakaiEmail = $channel !== 'whatsapp';
        $pakaiWa    = $channel !== 'email';
        if ($pakaiEmail && $email === '') fail('Alamat email wajib diisi untuk pengiriman OTP via Email.');
        if ($pakaiWa && $waNorm === '') fail('Nomor WhatsApp wajib diisi untuk pengiriman OTP via WhatsApp.');
        if ($channel === 'both' && ($email === '' || $waNorm === '')) fail('Mode "Keduanya" butuh alamat email DAN nomor WhatsApp.');
    }

    $st = $DB->prepare('INSERT INTO mfa_settings (user_id, enabled, channel, email, whatsapp) VALUES (?, ?, ?, ?, ?)
                        ON DUPLICATE KEY UPDATE enabled = VALUES(enabled), channel = VALUES(channel), email = VALUES(email), whatsapp = VALUES(whatsapp)');
    $st->bind_param('sisss', $uid, $enabled, $channel, $email, $waNorm);
    $st->execute();
    $st->close();

    if (!$enabled) {
        // MFA dimatikan -> bersihkan kode pending & daftar perangkat terpercaya
        $d1 = $DB->prepare('DELETE FROM mfa_codes WHERE user_id = ?');
        $d1->bind_param('s', $uid); $d1->execute(); $d1->close();
        $d2 = $DB->prepare('DELETE FROM mfa_devices WHERE user_id = ?');
        $d2->bind_param('s', $uid); $d2->execute(); $d2->close();
    }

    kaizenMfaDebugLog('SETTING user=' . $u['name'] . " enabled={$enabled} channel={$channel}");
    respond(['ok' => true, 'settings' => kaizenMfaSettings($DB, $uid), 'message' => $enabled ? 'MFA diaktifkan.' : 'MFA dimatikan.']);
}

case 'logout': {
    $_SESSION = [];
    session_destroy();
    // Kedaluwarsakan cookie sesi di browser juga, agar tidak ada sisa sesi sah
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 3600,
            'path'     => $p['path'] ?: '/',
            'domain'   => $p['domain'],
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'] ?: 'Lax',
        ]);
    }
    respond(['ok' => true, 'message' => 'Logout berhasil']);
}

/* ------------------------------------------------------------
 * 2b. changePassword — ganti password akun sendiri (butuh sesi)
 *     Setiap user boleh mengganti password miliknya sendiri.
 * ------------------------------------------------------------ */
case 'changePassword': {
    requireAuth();
    $current = (string)($body['currentPassword'] ?? '');
    $newp    = (string)($body['newPassword'] ?? '');
    if ($current === '' || $newp === '') fail('Password lama dan password baru wajib diisi');

    $uid = (string)$_SESSION['kaizen_user_id'];
    $stmt = $DB->prepare('SELECT id, username, password FROM users WHERE id = ? LIMIT 1');
    $stmt->bind_param('s', $uid);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$user) fail('User tidak ditemukan', 404);

    assertStrongPassword($newp, (string)($user['username'] ?? ''));

    $stored = (string)$user['password'];
    $ok = isPasswordHash($stored) ? password_verify($current, $stored) : ($stored === $current);
    if (!$ok) fail('Password lama salah!', 403);
    if (isPasswordHash($stored) && password_verify($newp, $stored)) fail('Password baru tidak boleh sama dengan password lama');

    $hash = password_hash($newp, PASSWORD_DEFAULT);
    $u2 = $DB->prepare('UPDATE users SET password = ? WHERE id = ?');
    $u2->bind_param('ss', $hash, $uid);
    $u2->execute();
    $u2->close();

    respond(['ok' => true, 'message' => 'Password berhasil diganti']);
}

/* ------------------------------------------------------------
 * 2c. updateProfilePhoto - ganti/hapus foto profil akun sendiri
 *     Semua user yang login boleh mengganti foto miliknya sendiri.
 *     Hanya menerima data-URL gambar atau string kosong (hapus).
 * ------------------------------------------------------------ */
case 'updateProfilePhoto': {
    requireAuth();
    $uid = (string)$_SESSION['kaizen_user_id'];
    $raw = $body['photo'] ?? '';
    if (!is_string($raw)) fail('Data foto tidak valid', 400);
    $raw = trim($raw);

    $st = $DB->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
    $st->bind_param('s', $uid);
    $st->execute();
    $st->store_result();
    if ($st->num_rows === 0) { $st->close(); fail('User tidak ditemukan', 404); }
    $st->close();

    $newPath = null;
    if ($raw !== '') {
        // Akun sendiri hanya boleh mengunggah data-URL gambar (bukan menunjuk path user lain).
        if (!preg_match('#^data:image/#i', $raw)) {
            fail('Format foto tidak valid: gunakan gambar JPG, PNG, atau WebP.', 400);
        }
        $clean = sanitizeProfilePhotoDataUrl($raw);
        $newPath = writeNewProfilePhotoFile($clean['bytes'], $clean['ext']);
    }

    // HANYA baris milik user yang sedang login; parameter user lain diabaikan.
    $up = $DB->prepare('UPDATE users SET photo = ? WHERE id = ?');
    $up->bind_param('ss', $newPath, $uid);
    if (!$up->execute()) {
        $up->close();
        if ($newPath !== null) @unlink(UPLOAD_DIR . DIRECTORY_SEPARATOR . basename($newPath));
        fail('Gagal menyimpan foto profil.', 500);
    }
    $up->close();

    respond([
        'ok'      => true,
        'photo'   => $newPath,
        'message' => $newPath === null ? 'Foto profil berhasil dihapus.' : 'Foto profil berhasil diperbarui.',
    ]);
}

/* ------------------------------------------------------------
 * 3. getInitialData (butuh sesi)
 * ------------------------------------------------------------ */
case 'getInitialData': {
    requireAuth();
    $payload = [];
    foreach ($TABLES as $sheet => $cfg) {
        try {
            $res = $DB->query('SELECT * FROM `' . $cfg['table'] . '` ORDER BY 1');
        } catch (mysqli_sql_exception $e) {
            // 1146 = tabel belum dimigrasi: jangan gagalkan seluruh data awal portal
            if ((int)$e->getCode() === 1146) { $payload[$sheet] = []; continue; }
            fail('Query gagal pada ' . $cfg['table'] . ': ' . $e->getMessage(), 500);
        }
        if ($res === false) fail('Query gagal pada ' . $cfg['table'] . ': ' . $DB->error, 500);
        $payload[$sheet] = rowsToApp($res, $cfg);
    }
    // Master Material memakai penyimpanan JSON (tanpa tabel MySQL)
    $payload['Materials'] = materialsRead();
    // Riwayat perubahan harga (Produk / Material / Curah); kosong bila tabel belum dimigrasi
    $payload['PriceHistory'] = priceHistoryRead();
    respond(['ok' => true] + $payload);
}

/* ------------------------------------------------------------
 * 4. reminders (butuh sesi) — temuan Gemba HSE & QC mendekati/lewat due
 * ------------------------------------------------------------ */
case 'reminders': {
    requireAuth();
    $items = [];
    foreach (['Gemba' => 'gemba_findings', 'GembaQc' => 'gemba_qc_findings'] as $sheetKey => $table) {
        $res = $DB->query("SELECT * FROM `$table` WHERE status <> 'Closed' AND due_date IS NOT NULL
                           AND (due_date <= CURDATE() + INTERVAL " . REMINDER_HOUR_REFRESH_DAYS . " DAY)");
        if ($res === false) continue;
        $rows = rowsToApp($res, $TABLES[$sheetKey]);
        foreach ($rows as $r) { $r['module'] = ($sheetKey === 'Gemba') ? 'gemba' : 'gemba-qc'; $items[] = $r; }
    }
    // urutkan: yang paling terlambat dulu
    usort($items, function($a, $b) { return strcmp($a['dueDate'] ?? '', $b['dueDate'] ?? ''); });
    respond(['ok' => true, 'items' => $items, 'thresholdDays' => REMINDER_HOUR_REFRESH_DAYS]);
}

/* ------------------------------------------------------------
 * 4b. uploadImage (butuh sesi) — simpan foto/dokumen form BAP ke uploads/
 *     Dipakai agar JSON `note` cukup menyimpan path, bukan base64.
 * ------------------------------------------------------------ */
case 'uploadImage': {
    requireAuth();
    $raw = (string)($body['data'] ?? '');
    if ($raw === '') fail('Data gambar wajib diisi');
    if (strlen($raw) > 8 * 1024 * 1024) fail('Ukuran gambar terlalu besar', 413);
    $prefix = preg_replace('/[^a-z0-9]/i', '', (string)($body['prefix'] ?? 'bap'));
    $field  = preg_replace('/[^a-z0-9]/i', '', (string)($body['field'] ?? 'img'));
    $path = storeBase64ToUploads($raw, $prefix !== '' ? $prefix : 'bap', $field !== '' ? $field : 'img', $IMG_EXTS, $DOC_EXTS);
    respond(['ok' => true, 'path' => $path]);
}

/* ------------------------------------------------------------
 * 5. saveRecord (butuh sesi)
 * ------------------------------------------------------------ */
case 'saveRecord': {
    requireAuth();
    $sheet = (string)($body['sheetName'] ?? '');
    if (!isset($TABLES[$sheet])) fail('sheetName tidak dikenal: ' . $sheet);
    // Hanya admin/superadmin boleh menyimpan data Users (akun & hak akses)
    if ($sheet === 'Users' && !in_array($_SESSION['kaizen_role'] ?? '', ['superadmin', 'admin'], true)) {
        fail('Tidak diizinkan: pengelolaan user hanya untuk Admin.', 403);
    }
    // Master Data (Produk/Customer): hanya Admin & Superadmin
    if (in_array($sheet, ['Products', 'Customers', 'Suppliers', 'Curahs'], true) && !in_array($_SESSION['kaizen_role'] ?? '', ['superadmin', 'admin'], true)) {
        fail('Tidak diizinkan: Master Data hanya untuk Admin.', 403);
    }
    $cfg = $TABLES[$sheet];
    $record = $body['record'] ?? null;
    if (!is_array($record) || empty($record['id'])) fail('record.id wajib ada');
    // ID ikut dirender ke atribut HTML/JS di klien -> batasi ke karakter aman
    $rid = (string)$record['id'];
    if (!preg_match('/^[A-Za-z0-9._:-]{1,64}$/', $rid)) fail('record.id tidak valid');

    // Proteksi akun: Admin tidak boleh mengubah akun Superadmin maupun membuat/menjadikan akun Superadmin
    if ($sheet === 'Users' && ($_SESSION['kaizen_role'] ?? '') === 'admin') {
        $adaRole = '';
        $stRole = $DB->prepare('SELECT role FROM users WHERE id = ? LIMIT 1');
        if ($stRole) {
            $stRole->bind_param('s', $rid);
            $stRole->execute();
            $rsRole = $stRole->get_result();
            if ($rsRole && ($rwRole = $rsRole->fetch_assoc())) $adaRole = (string)$rwRole['role'];
            $stRole->close();
        }
        if ($adaRole === 'superadmin') fail('Tidak diizinkan: akun Superadmin hanya dapat dikelola oleh Superadmin.', 403);
        if ((string)($record['role'] ?? '') === 'superadmin') fail('Tidak diizinkan: membuat/menjadikan akun Superadmin hanya untuk Superadmin.', 403);
    }

    $data = recordToColumns($record, $cfg, $sheet);
    if (!$data) fail('Tidak ada kolom dikenali di record');

    // Documents: pastikan file/URL tetap konsisten
    if ($sheet === 'Documents' && isset($data['file_data']) && $data['file_data'] === null && !isset($data['file_url'])) {
        unset($data['file_data']);   // tidak ada berkas baru — jangan reset yang lama
    }

    // Master Produk & Curah: catat harga lama sebelum upsert (dalam transaksi yang sama)
    $trackedType = $sheet === 'Products' ? 'product' : ($sheet === 'Curahs' ? 'curah' : null);
    $oldRow = null;
    if ($trackedType !== null) {
        $DB->begin_transaction();
        $stOld = $DB->prepare('SELECT * FROM `' . $cfg['table'] . '` WHERE id = ? LIMIT 1 FOR UPDATE');
        if (!$stOld) fail('Gagal memeriksa harga lama: ' . $DB->error, 500);
        $stOld->bind_param('s', $rid);
        $stOld->execute();
        $resOld = $stOld->get_result();
        if ($resOld && ($rowOld = $resOld->fetch_assoc())) $oldRow = $rowOld;
        $stOld->close();
    }

    $cols = array_keys($data);
    $ph   = implode(',', array_fill(0, count($cols), '?'));
    $upd  = [];
    foreach ($cols as $c) if ($c !== 'created_at') $upd[] = "`$c` = VALUES(`$c`)";   // created_at tidak diubah saat update
    $sql  = 'INSERT INTO `' . $cfg['table'] . '` (`' . implode('`,`', $cols) . "`) VALUES ($ph)"
          . ($upd ? ' ON DUPLICATE KEY UPDATE ' . implode(', ', $upd) : '');

    $types = '';
    $bind  = [];
    foreach ($data as $v) { $types .= 's'; $bind[] = $v === null ? null : (string)$v; }
    $stmt = $DB->prepare($sql);
    if (!$stmt) fail('Prepare gagal: ' . $DB->error, 500);
    $stmt->bind_param($types, ...$bind);
    if (!$stmt->execute()) fail('Simpan gagal: ' . $stmt->error, 500);
    $stmt->close();

    // Catat perubahan harga (hanya bila record sudah ada & kolom price ikut dikirim)
    if ($trackedType !== null) {
        if ($oldRow !== null && array_key_exists('price', $data)) {
            $codeCol = $sheet === 'Products' ? 'part_no' : 'curah_id';
            $nameCol = $sheet === 'Products' ? 'part_name' : 'name';
            $codeNow = (array_key_exists($codeCol, $data) && $data[$codeCol] !== null && $data[$codeCol] !== '')
                ? (string)$data[$codeCol] : (string)($oldRow[$codeCol] ?? '');
            $nameNow = (array_key_exists($nameCol, $data) && $data[$nameCol] !== null && $data[$nameCol] !== '')
                ? (string)$data[$nameCol] : (string)($oldRow[$nameCol] ?? '');
            priceHistoryInsert($trackedType, $rid, $codeNow, $nameNow, $oldRow['price'] ?? null, $data['price'], 'edit');
        }
        $DB->commit();
    }

    // Balas dengan isi record final dari DB (kolom foto/dokumen sudah berupa path uploads/,
    // password tetap di-mask oleh rowToApp) -> dipakai klien untuk menyegarkan cache lokal
    $sel = $DB->prepare('SELECT * FROM `' . $cfg['table'] . '` WHERE id = ? LIMIT 1');
    $final = null;
    if ($sel) {
        $sel->bind_param('s', $rid);
        $sel->execute();
        $resSel = $sel->get_result();
        if ($resSel) {
            $rowSel = $resSel->fetch_assoc();
            if ($rowSel) $final = rowToApp($rowSel, $cfg);
        }
        $sel->close();
    }

    $resp = ['ok' => true, 'sheetName' => $sheet, 'id' => $rid, 'record' => $final];
    if ($trackedType !== null) {
        $resp['priceHistoryTarget'] = ['masterType' => $trackedType, 'recordId' => $rid];
        $resp['priceHistory'] = priceHistoryRead($trackedType, $rid);
    }
    respond($resp);
}

/* ------------------------------------------------------------
 * 5b. Master Material (JSON) — list / simpan / hapus / impor
 *     Baca boleh semua user login; tulis hanya Admin & Superadmin.
 * ------------------------------------------------------------ */
case 'getMaterials': {
    requireAuth();
    respond(['ok' => true, 'items' => materialsRead()]);
}

case 'saveMaterial': {
    requireAuth();
    requireMasterAdmin();
    $input = $body['record'] ?? null;
    if (!is_array($input)) fail('record wajib diisi');
    $priceInput = array_key_exists('price', $input) ? $input['price'] : ($input['harga'] ?? null);
    if (normalizePriceValue($priceInput) === false) fail('Harga tidak valid: harus berupa angka 0 atau lebih.', 400);
    if (array_key_exists('status', $input)) normalizeMasterStatus($input['status'], true);
    $rec = materialsRecord($input);
    if ($rec['name'] === '') fail('Nama material wajib diisi');
    if ($rec['materialId'] === '') fail('Kode material wajib diisi');

    $list = materialsRead();
    $found = false;
    $oldRow = null;
    foreach ($list as $i => $row) {
        if ((string)($row['id'] ?? '') === $rec['id']) {
            $oldRow = $row;
            $rec['createdAt'] = (string)($row['createdAt'] ?? $rec['createdAt']);
            $list[$i] = $rec;
            $found = true;
            break;
        }
    }
    if (!$found) $list[] = $rec;

    // Riwayat harga + penyimpanan JSON material: bila salah satu gagal, riwayat dibatalkan
    $DB->begin_transaction();
    if ($oldRow !== null) {
        priceHistoryInsert('material', $rec['id'], $rec['materialId'], $rec['name'], $oldRow['price'] ?? null, $rec['price'], 'edit');
    }
    if (!materialsWrite($list)) {
        $DB->rollback();
        fail('Gagal menyimpan master material di server.', 500);
    }
    $DB->commit();

    respond([
        'ok' => true,
        'record' => $rec,
        'items' => array_values($list),
        'priceHistoryTarget' => ['masterType' => 'material', 'recordId' => $rec['id']],
        'priceHistory' => priceHistoryRead('material', $rec['id']),
    ]);
}

case 'deleteMaterial': {
    requireAuth();
    requireMasterAdmin();
    $id = trim((string)($body['recordId'] ?? ''));
    if ($id === '' || !preg_match('/^[A-Za-z0-9._:-]{1,64}$/', $id)) fail('recordId tidak valid');
    $list = materialsRead();
    $sisa = array_values(array_filter($list, static fn(array $row): bool => (string)($row['id'] ?? '') !== $id));
    if (count($sisa) === count($list)) fail('Data material tidak ditemukan', 404);
    $DB->begin_transaction();
    priceHistoryDeleteRecord('material', $id);
    if (!materialsWrite($sisa)) {
        $DB->rollback();
        fail('Gagal menghapus master material di server.', 500);
    }
    $DB->commit();
    respond(['ok' => true, 'id' => $id, 'items' => $sisa]);
}

case 'importMaterials': {
    requireAuth();
    requireMasterAdmin();
    $records = $body['records'] ?? null;
    if (!is_array($records)) fail('records wajib berupa array');
    if (count($records) > 5000) fail('Maksimal 5.000 baris per sekali impor.', 413);

    $list = materialsRead();
    $added = 0; $updated = 0; $skipped = 0;
    $pendingHistory = [];
    foreach ($records as $raw) {
        if (!is_array($raw)) { $skipped++; continue; }
        $hasStatus = array_key_exists('status', $raw) && is_scalar($raw['status']) && trim((string)$raw['status']) !== '';
        $rec = materialsRecord($raw);
        if ($rec['name'] === '') { $skipped++; continue; }

        // Cocokkan: id -> kode material -> nama material (tanpa peduli huruf besar/kecil)
        $match = null;
        foreach ($list as $i => $row) {
            if ((string)($row['id'] ?? '') === $rec['id']) { $match = $i; break; }
        }
        if ($match === null && $rec['materialId'] !== '') {
            foreach ($list as $i => $row) {
                if (strcasecmp((string)($row['materialId'] ?? ''), $rec['materialId']) === 0) { $match = $i; break; }
            }
        }
        if ($match === null) {
            foreach ($list as $i => $row) {
                if (strcasecmp(trim((string)($row['name'] ?? '')), $rec['name']) === 0) { $match = $i; break; }
            }
        }

        if ($match !== null) {
            $old = $list[$match];
            // Jangan kosongkan kolom lama bila baris impor tidak mengisinya
            foreach (['materialId', 'unit', 'category', 'description', 'price'] as $k) {
                if ($rec[$k] === '') $rec[$k] = (string)($old[$k] ?? '');
            }
            // Status lama dipertahankan bila kolom Status tidak ada/kosong di baris impor
            if (!$hasStatus) $rec['status'] = normalizeMasterStatus($old['status'] ?? '');
            $rec['id'] = (string)($old['id'] ?? $rec['id']);
            $rec['createdAt'] = (string)($old['createdAt'] ?? $rec['createdAt']);
            if (priceCents($old['price'] ?? null) !== priceCents($rec['price'] ?? null)) {
                $pendingHistory[] = [$rec['id'], $rec['materialId'], $rec['name'], $old['price'] ?? null, $rec['price']];
            }
            $list[$match] = $rec;
            $updated++;
        } else {
            // Baris baru tanpa kode -> buat kode otomatis agar tetap tersimpan rapi
            if ($rec['materialId'] === '') {
                $rec['materialId'] = 'MAT-' . date('ymd') . '-' . strtoupper(substr(hash('sha256', $rec['name'] . microtime(true)), 0, 5));
            }
            $list[] = $rec;
            $added++;
        }
    }
    // Riwayat harga hasil impor + penyimpanan JSON material dalam satu transaksi
    $DB->begin_transaction();
    foreach ($pendingHistory as $h) {
        priceHistoryInsert('material', $h[0], $h[1], $h[2], $h[3], $h[4], 'import');
    }
    if (!materialsWrite($list)) {
        $DB->rollback();
        fail('Gagal menyimpan hasil impor master material.', 500);
    }
    $DB->commit();
    respond([
        'ok' => true,
        'added' => $added,
        'updated' => $updated,
        'skipped' => $skipped,
        'total' => count($list),
        'items' => array_values($list),
        'priceHistory' => priceHistoryRead(),
    ]);
}

/* ------------------------------------------------------------
 * 6. deleteRecord (butuh sesi)
 * ------------------------------------------------------------ */
case 'deleteRecord': {
    requireAuth();
    $sheet = (string)($body['sheetName'] ?? '');
    if (!isset($TABLES[$sheet])) fail('sheetName tidak dikenal: ' . $sheet);
    // Pola izin hapus (permintaan pemilik):
    //  - AKUN USER (sheet Users): hanya Superadmin
    //  - DATA OPERASIONAL (Tiket/Aset/Gemba/GembaQc/Dokumen/Folder):
    //    Superadmin, Admin IT&HSE, Manager, Supervisor, Officer
    $role = $_SESSION['kaizen_role'] ?? '';
    $id   = (string)($body['recordId'] ?? '');
    if ($sheet === 'Users') {
        if ($role !== 'superadmin') fail('Tidak diizinkan: hapus akun hanya untuk Superadmin.', 403);
    } else if (in_array($sheet, ['Products', 'Customers', 'Suppliers', 'Curahs'], true)) {
        if (!in_array($role, ['superadmin', 'admin'], true)) fail('Tidak diizinkan: Master Data hanya untuk Admin.', 403);
    } else if ($sheet === 'Qc') {
        // Papan Material Receipt: semua peran yang login boleh menghapus data QC/kedatangan
        // (permintaan pemilik). Report Supplier juga tersimpan di sheet Qc (category
        // 'report_supplier'), jadi khusus kategori itu tetap ikuti aturan peran manajerial.
        if ($role === '') fail('Tidak diizinkan: sesi tidak valid.', 403);
        $catQc = null;
        if ($id !== '') {
            $stmtCat = $DB->prepare('SELECT category FROM `' . $TABLES['Qc']['table'] . '` WHERE id = ? LIMIT 1');
            if (!$stmtCat) fail('Gagal memeriksa kategori data QC.', 500);
            $stmtCat->bind_param('s', $id);
            $stmtCat->execute();
            $stmtCat->bind_result($catQc);
            $stmtCat->fetch();
            $stmtCat->close();
        }
        if ($catQc === 'report_supplier' && !in_array($role, ['superadmin', 'admin', 'manager', 'supervisor', 'officer'], true)) {
            fail('Tidak diizinkan: hapus Report Supplier hanya untuk peran manajerial.', 403);
        }
    } else if (!in_array($role, ['superadmin', 'admin', 'manager', 'supervisor', 'officer'], true)) {
        fail('Tidak diizinkan: peranmu tidak berhak menghapus data.', 403);
    }
    $cfg = $TABLES[$sheet];
    if ($id === '') fail('recordId wajib ada');
    if (!preg_match('/^[A-Za-z0-9._:-]{1,64}$/', $id)) fail('recordId tidak valid');

    // Hapus riwayat harga bersama record master (Produk / Curah) dalam satu transaksi
    $trackedType = $sheet === 'Products' ? 'product' : ($sheet === 'Curahs' ? 'curah' : null);
    if ($trackedType !== null) {
        $DB->begin_transaction();
        priceHistoryDeleteRecord($trackedType, $id);
    }
    $stmt = $DB->prepare('DELETE FROM `' . $cfg['table'] . '` WHERE id = ?');
    if (!$stmt) {
        if ($trackedType !== null) $DB->rollback();
        fail('Hapus gagal: ' . $DB->error, 500);
    }
    $stmt->bind_param('s', $id);
    if (!$stmt->execute()) {
        $err = $stmt->error;
        $stmt->close();
        if ($trackedType !== null) $DB->rollback();
        fail('Hapus gagal: ' . $err, 500);
    }
    $stmt->close();
    if ($trackedType !== null) $DB->commit();

    respond(['ok' => true, 'sheetName' => $sheet, 'id' => $id]);
}

/* ------------------------------------------------------------
 * 7. list per sheet (butuh sesi)
 * ------------------------------------------------------------ */
case 'list': {
    requireAuth();
    $sheet = $_GET['sheet'] ?? '';
    if (!isset($TABLES[$sheet])) fail('sheetName tidak dikenal: ' . $sheet);
    $res = $DB->query('SELECT * FROM `' . $TABLES[$sheet]['table'] . '`');
    $rows = rowsToApp($res, $TABLES[$sheet]);
    respond(['ok' => true, $sheet => $rows]);
}

default:
    fail('Operasi tidak dikenal. Gunakan: login | logout | getInitialData | saveRecord | deleteRecord | list | reminders | getMaterials | saveMaterial | deleteMaterial | importMaterials');
}
