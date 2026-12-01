<?php
session_start();

class Database {
    public static function koneksi() {
        return new PDO(
            "mysql:host=localhost;dbname=uang_kas;charset=utf8mb4",
            "root",
            "",
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
    }
}

/* Membuat tabel akun untuk fitur login */
class PersiapanAkun {
    public static function buat($db) {
        $db->exec("CREATE TABLE IF NOT EXISTS auth_users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(50) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            role VARCHAR(20) NOT NULL
        )");

        $jumlah = (int) $db->query("SELECT COUNT(*) FROM auth_users")->fetchColumn();

        if ($jumlah === 0) {
            $sql = $db->prepare(
                "INSERT INTO auth_users (username, password, role) VALUES (?, ?, ?)"
            );
            $sql->execute(["admin", password_hash("admin123", PASSWORD_DEFAULT), "admin"]);
            $sql->execute(["pengurus", password_hash("pengurus123", PASSWORD_DEFAULT), "pengurus"]);
        }
    }
}

/* CLASS AUTHENTICATION: login, logout, dan pengecekan sesi */
class Authentication {
    public static function login($db, $username, $password) {
        $sql = $db->prepare("SELECT * FROM auth_users WHERE username = ?");
        $sql->execute([$username]);
        $akun = $sql->fetch(PDO::FETCH_ASSOC);

        if ($akun && password_verify($password, $akun["password"])) {
            session_regenerate_id(true);
            $_SESSION["akun"] = [
                "username" => $akun["username"],
                "role" => $akun["role"]
            ];
            return true;
        }
        return false;
    }

    public static function sudahLogin() {
        return isset($_SESSION["akun"]);
    }

    public static function pengguna() {
        return $_SESSION["akun"] ?? null;
    }

    public static function logout() {
        $_SESSION = [];
        session_destroy();
    }
}

/* CLASS AUTHORIZATION ACCESS: mengatur hak akses pengguna */
class AuthorizationAccess {
    public static function izinkan($roleYangDiizinkan) {
        if (!Authentication::sudahLogin()) {
            return false;
        }
        return in_array(Authentication::pengguna()["role"], $roleYangDiizinkan, true);
    }

    public static function wajibAdmin() {
        if (!self::izinkan(["admin"])) {
            http_response_code(403);
            exit("Akses ditolak. Fitur ini hanya dapat digunakan oleh Admin.");
        }
    }
}

class Orang {
    protected $nama;

    public function __construct($nama) {
        $this->nama = $nama;
    }

    public function getNama() {
        return $this->nama;
    }
}

class Anggota extends Orang {
    private $db;

    public function __construct($nama, $db) {
        parent::__construct($nama);
        $this->db = $db;
    }

    public function tambah() {
        $sql = $this->db->prepare("INSERT INTO anggota (nama) VALUES (?)");
        $sql->execute([$this->nama]);
    }

    public static function tampil($db) {
        return $db->query("SELECT * FROM anggota")->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function ubah($db, $id, $nama) {
        $sql = $db->prepare("UPDATE anggota SET nama=? WHERE id=?");
        $sql->execute([$nama, $id]);
    }

    public static function hapus($db, $id) {
        $db->beginTransaction();
        $sql = $db->prepare("DELETE FROM pembayaran WHERE anggota_id=?");
        $sql->execute([$id]);
        $sql = $db->prepare("DELETE FROM anggota WHERE id=?");
        $sql->execute([$id]);
        $db->commit();
    }
}

class Pengurus extends Orang {
    public function status() {
        return "Pengurus Kas";
    }
}

class Pembayaran {
    private $jumlah;

    public function __construct($jumlah) {
        $this->jumlah = $jumlah;
    }

    public function tambah($db, $anggota_id) {
        $sql = $db->prepare(
            "INSERT INTO pembayaran (anggota_id, jumlah, tanggal) VALUES (?, ?, CURDATE())"
        );
        $sql->execute([$anggota_id, $this->jumlah]);
    }

    public static function tampil($db) {
        $sql = "SELECT pembayaran.*, anggota.nama
                FROM pembayaran
                JOIN anggota ON pembayaran.anggota_id = anggota.id
                ORDER BY pembayaran.id DESC";
        return $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function ubah($db, $id, $jumlah) {
        $sql = $db->prepare("UPDATE pembayaran SET jumlah=? WHERE id=?");
        $sql->execute([$jumlah, $id]);
    }

    public static function hapus($db, $id) {
        $sql = $db->prepare("DELETE FROM pembayaran WHERE id=?");
        $sql->execute([$id]);
    }
}

class Kas {
    public static function total($db) {
        return $db->query("SELECT COALESCE(SUM(jumlah), 0) FROM pembayaran")->fetchColumn();
    }
}

$db = Database::koneksi();
PersiapanAkun::buat($db);

/* Proses login dan logout */
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["aksi"] ?? "") === "login") {
    if (Authentication::login($db, $_POST["username"] ?? "", $_POST["password"] ?? "")) {
        header("Location: quiz1.php");
        exit;
    }
    $pesanLogin = "Username atau password salah.";
}

if (isset($_GET["logout"])) {
    Authentication::logout();
    header("Location: quiz1.php");
    exit;
}

/* Semua halaman utama wajib login */
if (!Authentication::sudahLogin()) {
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - Uang Kas</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, sans-serif; background: linear-gradient(135deg,#dbeafe,#eef2ff); min-height:100vh; display:flex; align-items:center; justify-content:center; padding:20px; }
        .login-box { background:white; width:100%; max-width:390px; padding:32px; border-radius:16px; box-shadow:0 10px 30px #1e3a8a20; }
        h2 { color:#1e3a8a; text-align:center; margin-top:0; }
        p { color:#64748b; text-align:center; }
        input { width:100%; padding:12px; margin:8px 0 16px; border:1px solid #cbd5e1; border-radius:8px; }
        button { width:100%; padding:12px; background:#2563eb; color:white; border:0; border-radius:8px; cursor:pointer; font-weight:bold; }
        button:hover { background:#1d4ed8; }
        .error { background:#fee2e2; color:#b91c1c; padding:10px; border-radius:8px; text-align:center; }
        .contoh { font-size:13px; line-height:1.7; background:#eff6ff; padding:12px; border-radius:8px; margin-top:18px; }
    </style>
</head>
<body>
<div class="login-box">
    <h2>Login Uang Kas</h2>
    <p>Silakan masuk untuk mengelola uang kas.</p>
    <?php if (!empty($pesanLogin)) { ?><div class="error"><?= htmlspecialchars($pesanLogin) ?></div><?php } ?>
    <form method="POST">
        <input type="hidden" name="aksi" value="login">
        <label>Username</label>
        <input type="text" name="username" placeholder="Masukkan username" required>
        <label>Password</label>
        <input type="password" name="password" placeholder="Masukkan password" required>
        <button type="submit">Masuk</button>
    </form>
    <div class="contoh">
        <b>Akun awal:</b><br>
        Admin: admin / admin123<br>
        Pengurus: pengurus / pengurus123
    </div>
</div>
</body>
</html>
<?php
    exit;
}

/* Proses CRUD setelah pengguna berhasil login */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["aksi"]) && $_POST["aksi"] !== "login") {
    $aksi = $_POST["aksi"];

    // Hanya Admin yang boleh mengubah atau menghapus data.
    if (in_array($aksi, ["tambah_anggota", "ubah_anggota", "hapus_anggota", "ubah_pembayaran", "hapus_pembayaran"], true)) {
        AuthorizationAccess::wajibAdmin();
    }

    if ($aksi === "tambah_anggota") {
        $anggotaBaru = new Anggota(trim($_POST["nama"]), $db);
        $anggotaBaru->tambah();
    } elseif ($aksi === "ubah_anggota") {
        Anggota::ubah($db, $_POST["id"], trim($_POST["nama"]));
    } elseif ($aksi === "hapus_anggota") {
        Anggota::hapus($db, $_POST["id"]);
    } elseif ($aksi === "tambah_pembayaran") {
        $bayar = new Pembayaran($_POST["jumlah"]);
        $bayar->tambah($db, $_POST["anggota_id"]);
    } elseif ($aksi === "ubah_pembayaran") {
        Pembayaran::ubah($db, $_POST["id"], $_POST["jumlah"]);
    } elseif ($aksi === "hapus_pembayaran") {
        Pembayaran::hapus($db, $_POST["id"]);
    }

    header("Location: quiz1.php");
    exit;
}

$anggota = Anggota::tampil($db);
$pembayaran = Pembayaran::tampil($db);
$akunAktif = Authentication::pengguna();
$isAdmin = AuthorizationAccess::izinkan(["admin"]);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sistem Uang Kas Anak Rumahan</title>
<style>
    * { box-sizing: border-box; }
    body { margin:0; font-family:Arial,sans-serif; background:#f1f5f9; color:#1e293b; }
    .navbar { background:#1e40af; color:white; padding:18px 6%; display:flex; justify-content:space-between; align-items:center; gap:15px; flex-wrap:wrap; }
    .navbar h2 { margin:0; font-size:21px; }
    .navbar a { color:white; text-decoration:none; background:#dc2626; padding:9px 14px; border-radius:7px; }
    .container { max-width:1100px; margin:28px auto; padding:0 18px; }
    .welcome { background:#dbeafe; padding:15px 18px; border-radius:10px; margin-bottom:20px; }
    .grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(280px,1fr)); gap:20px; }
    .card { background:white; padding:22px; border-radius:12px; box-shadow:0 3px 12px #0f172a0d; margin-bottom:20px; }
    h3 { color:#1e40af; margin-top:0; }
    input,select { padding:10px; border:1px solid #cbd5e1; border-radius:7px; margin:6px 0; max-width:100%; }
    input[type=text],input[type=number],select { width:100%; }
    button { border:0; background:#2563eb; color:white; padding:9px 13px; border-radius:7px; cursor:pointer; margin:3px 0; }
    button:hover { background:#1d4ed8; }
    .hapus { background:#dc2626; }
    .ubah-form { display:flex; gap:6px; flex-wrap:wrap; align-items:center; }
    .ubah-form input { flex:1; min-width:100px; }
    table { width:100%; border-collapse:collapse; }
    th,td { padding:11px; border-bottom:1px solid #e2e8f0; text-align:left; }
    th { background:#eff6ff; color:#1e40af; }
    .table-wrap { overflow-x:auto; }
    .total { font-size:27px; font-weight:bold; color:#15803d; }
    .role { font-weight:bold; color:#1d4ed8; }
    @media(max-width:600px) { .navbar { padding:15px 18px; } .card { padding:16px; } }
</style>
</head>
<body>
<div class="navbar">
    <h2>Sistem Pengelolaan Uang Kas Anak Rumahan</h2>
    <a href="?logout=1">Logout</a>
</div>

<div class="container">
    <div class="welcome">
        Selamat datang, <b><?= htmlspecialchars($akunAktif["username"]) ?></b>!
        Hak akses: <span class="role"><?= htmlspecialchars(ucfirst($akunAktif["role"])) ?></span>
        <?php if (!$isAdmin) { ?><br>Pengurus dapat melihat data dan menambahkan pembayaran.<?php } ?>
    </div>

    <div class="grid">
        <?php if ($isAdmin) { ?>
        <div class="card">
            <h3>Tambah Anggota</h3>
            <form method="POST">
                <input type="hidden" name="aksi" value="tambah_anggota">
                <label>Nama anggota</label>
                <input type="text" name="nama" placeholder="Nama anggota" required>
                <button type="submit">Simpan Anggota</button>
            </form>
        </div>
        <?php } ?>

        <div class="card">
            <h3>Tambah Pembayaran Kas</h3>
            <form method="POST">
                <input type="hidden" name="aksi" value="tambah_pembayaran">
                <label>Anggota</label>
                <select name="anggota_id" required>
                    <option value="">Pilih anggota</option>
                    <?php foreach ($anggota as $a) { ?>
                        <option value="<?= $a["id"] ?>"><?= htmlspecialchars($a["nama"]) ?></option>
                    <?php } ?>
                </select>
                <label>Jumlah pembayaran (Rp)</label>
                <input type="number" name="jumlah" min="1" placeholder="Contoh: 10000" required>
                <button type="submit">Simpan Pembayaran</button>
            </form>
        </div>
    </div>

    <div class="card">
        <h3>Data Anggota</h3>
        <div class="table-wrap">
        <table>
            <tr><th>ID</th><th>Nama Anggota</th><?php if ($isAdmin) { ?><th>Aksi</th><?php } ?></tr>
            <?php foreach ($anggota as $a) { ?>
            <tr>
                <td><?= $a["id"] ?></td>
                <td><?= htmlspecialchars($a["nama"]) ?></td>
                <?php if ($isAdmin) { ?>
                <td>
                    <form method="POST" class="ubah-form">
                        <input type="hidden" name="aksi" value="ubah_anggota">
                        <input type="hidden" name="id" value="<?= $a["id"] ?>">
                        <input type="text" name="nama" value="<?= htmlspecialchars($a["nama"]) ?>" required>
                        <button type="submit">Ubah</button>
                    </form>
                    <form method="POST" onsubmit="return confirm('Hapus anggota ini beserta riwayat pembayarannya?')">
                        <input type="hidden" name="aksi" value="hapus_anggota">
                        <input type="hidden" name="id" value="<?= $a["id"] ?>">
                        <button class="hapus" type="submit">Hapus</button>
                    </form>
                </td>
                <?php } ?>
            </tr>
            <?php } ?>
        </table>
        </div>
    </div>

    <div class="card">
        <h3>Riwayat Pembayaran</h3>
        <div class="table-wrap">
        <table>
            <tr><th>Anggota</th><th>Jumlah</th><th>Tanggal</th><?php if ($isAdmin) { ?><th>Aksi</th><?php } ?></tr>
            <?php foreach ($pembayaran as $p) { ?>
            <tr>
                <td><?= htmlspecialchars($p["nama"]) ?></td>
                <td>Rp<?= number_format($p["jumlah"], 0, ",", ".") ?></td>
                <td><?= htmlspecialchars($p["tanggal"]) ?></td>
                <?php if ($isAdmin) { ?>
                <td>
                    <form method="POST" class="ubah-form">
                        <input type="hidden" name="aksi" value="ubah_pembayaran">
                        <input type="hidden" name="id" value="<?= $p["id"] ?>">
                        <input type="number" name="jumlah" value="<?= $p["jumlah"] ?>" min="1" required>
                        <button type="submit">Ubah</button>
                    </form>
                    <form method="POST" onsubmit="return confirm('Hapus pembayaran ini?')">
                        <input type="hidden" name="aksi" value="hapus_pembayaran">
                        <input type="hidden" name="id" value="<?= $p["id"] ?>">
                        <button class="hapus" type="submit">Hapus</button>
                    </form>
                </td>
                <?php } ?>
            </tr>
            <?php } ?>
        </table>
        </div>
    </div>

    <div class="card">
        <h3>Total Uang Kas</h3>
        <div class="total">Rp<?= number_format(Kas::total($db), 0, ",", ".") ?></div>
    </div>
</div>
</body>
</html>
