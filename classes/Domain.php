<?php
declare(strict_types=1);

/** Normalisasi nomor polisi: trim, rapikan spasi ganda, dan huruf kapital. */
function normalizePlate(string $plate): string
{
    $cleaned = preg_replace('/\s+/', ' ', trim($plate)) ?? '';
    return strtoupper($cleaned);
}

/** Katalog resmi Fakultas dan Program Studi UBP Karawang. */
class CampusCatalog
{
    public static function faculties(): array
    {
        return [
            'Fakultas Ekonomi dan Bisnis' => [
                'Manajemen',
                'Akuntansi',
            ],
            'Fakultas Ilmu Komputer' => [
                'Teknik Informatika',
                'Sistem Informasi',
            ],
            'Fakultas Keguruan dan Ilmu Pendidikan' => [
                'Pendidikan Guru Sekolah Dasar (PGSD)',
                'Pendidikan Pancasila dan Kewarganegaraan (PPKn)',
                'Pendidikan Agama Islam (PAI)',
            ],
            'Fakultas Psikologi' => [
                'Psikologi',
            ],
            'Fakultas Hukum' => [
                'Ilmu Hukum',
            ],
            'Fakultas Farmasi' => [
                'Farmasi',
            ],
            'Fakultas Teknik' => [
                'Teknik Industri',
                'Teknik Mesin',
            ],
        ];
    }

    public static function isValidPair(string $faculty, string $studyProgram): bool
    {
        $catalog = self::faculties();
        return isset($catalog[$faculty]) && in_array($studyProgram, $catalog[$faculty], true);
    }

    /** @return array{faculty: string, study_program: string} */
    public static function validate(string $faculty, string $studyProgram): array
    {
        $faculty = trim($faculty);
        $studyProgram = trim($studyProgram);
        $catalog = self::faculties();

        if ($faculty === '' || !isset($catalog[$faculty])) {
            throw new InvalidArgumentException('Silakan pilih Fakultas yang valid terlebih dahulu.');
        }
        if ($studyProgram === '' || !in_array($studyProgram, $catalog[$faculty], true)) {
            throw new InvalidArgumentException('Silakan pilih Program Studi yang sesuai dengan Fakultas yang dipilih.');
        }

        return [
            'faculty' => $faculty,
            'study_program' => $studyProgram,
        ];
    }
}

/** Contoh penerapan PBO yang dipakai langsung oleh aplikasi parkir. */
interface Labelable
{
    public function getLabel(): string;
}

abstract class UserAccount implements Labelable
{
    private int $id;
    private string $name;

    public function __construct(int $id, string $name)
    {
        $this->id = $id;
        $this->name = $name;
    }

    public function getId(): int { return $this->id; }
    public function getName(): string { return $this->name; }

    abstract public function getRoleKey(): string;
    abstract public function getLabel(): string;

    public function isStaff(): bool { return false; }
    public function canManageUsers(): bool { return false; }
    public function canDeleteRecords(): bool { return false; }
    public function canScanParking(): bool { return false; }
    public function canViewAllReports(): bool { return false; }
    public function canManageOwnVehicles(): bool { return false; }
    public function getDefaultPurpose(): string { return 'Aktivitas Kampus'; }
}

class AdminAccount extends UserAccount
{
    public function getRoleKey(): string { return 'admin'; }
    public function getLabel(): string { return 'Administrator'; }
    public function isStaff(): bool { return true; }
    public function canManageUsers(): bool { return true; }
    public function canDeleteRecords(): bool { return true; }
    public function canScanParking(): bool { return true; }
    public function canViewAllReports(): bool { return true; }
    public function getDefaultPurpose(): string { return 'Administrasi Kampus'; }
}

class OfficerAccount extends UserAccount
{
    public function getRoleKey(): string { return 'petugas'; }
    public function getLabel(): string { return 'Petugas Parkir'; }
    public function isStaff(): bool { return true; }
    public function canScanParking(): bool { return true; }
    public function canViewAllReports(): bool { return true; }
    public function getDefaultPurpose(): string { return 'Operasional Parkir'; }
}

class StudentAccount extends UserAccount
{
    public function getRoleKey(): string { return 'mahasiswa'; }
    public function getLabel(): string { return 'Mahasiswa'; }
    public function canManageOwnVehicles(): bool { return true; }
    public function getDefaultPurpose(): string { return 'Perkuliahan (Mahasiswa)'; }
}

class LecturerAccount extends UserAccount
{
    public function getRoleKey(): string { return 'dosen'; }
    public function getLabel(): string { return 'Dosen'; }
    public function canManageOwnVehicles(): bool { return true; }
    public function getDefaultPurpose(): string { return 'Mengajar / Akademik (Dosen)'; }
}

class UserAccountFactory
{
    public static function create(int $id, string $name, string $role): UserAccount
    {
        switch ($role) {
            case 'admin':
                return new AdminAccount($id, $name);
            case 'mahasiswa':
                return new StudentAccount($id, $name);
            case 'dosen':
                return new LecturerAccount($id, $name);
            case 'petugas':
            default:
                return new OfficerAccount($id, $name);
        }
    }
}

abstract class Vehicle implements Labelable
{
    private string $plateNumber;
    private string $ownerName;

    public function __construct(string $plateNumber, string $ownerName)
    {
        $this->plateNumber = normalizePlate($plateNumber);
        $this->ownerName = trim($ownerName);
    }

    public function getPlateNumber(): string { return $this->plateNumber; }
    public function getOwnerName(): string { return $this->ownerName; }
    abstract public function getLabel(): string;

    public function isValid(): bool
    {
        $ownerLen = mb_strlen($this->ownerName);
        return (bool)preg_match('/^[A-Z0-9][A-Z0-9 -]{2,14}$/', $this->plateNumber)
            && $ownerLen > 0
            && $ownerLen <= 100;
    }
}

class Motorcycle extends Vehicle
{
    public function getLabel(): string { return 'Motor'; }
}

class Car extends Vehicle
{
    public function getLabel(): string { return 'Mobil'; }
}

class OtherVehicle extends Vehicle
{
    public function getLabel(): string { return 'Lainnya'; }
}

class VehicleFactory
{
    public static function create(string $type, string $plate, string $owner): ?Vehicle
    {
        switch ($type) {
            case 'Motor': return new Motorcycle($plate, $owner);
            case 'Mobil': return new Car($plate, $owner);
            case 'Lainnya': return new OtherVehicle($plate, $owner);
            default: return null;
        }
    }
}

class ParkingRecord
{
    private Vehicle $vehicle;
    private string $purpose;
    private int $recordedBy;
    private ?int $parkingAreaId;

    public function __construct(Vehicle $vehicle, string $purpose, int $recordedBy, ?int $parkingAreaId = null)
    {
        $this->vehicle = $vehicle;
        $this->purpose = trim($purpose);
        $this->recordedBy = $recordedBy;
        $this->parkingAreaId = ($parkingAreaId !== null && $parkingAreaId > 0) ? $parkingAreaId : null;
    }

    public function getVehicle(): Vehicle { return $this->vehicle; }
    public function getPurpose(): string { return $this->purpose; }
    public function getRecordedBy(): int { return $this->recordedBy; }
    public function getParkingAreaId(): ?int { return $this->parkingAreaId; }
    public function isValid(): bool { return $this->vehicle->isValid() && $this->recordedBy > 0; }
}

/** Pembatas percobaan login gagal berbasis IP + username (anti brute-force). */
class LoginRateLimiter
{
    private const MAX_ATTEMPTS = 5;
    private const WINDOW_SECONDS = 600; // 10 menit

    private static function storagePath(string $key): string
    {
        return rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'parkir_ubp_rl_' . hash('sha256', $key) . '.json';
    }

    private static function readAttempts(string $path): array
    {
        if (!is_file($path)) {
            return [];
        }
        $raw = @file_get_contents($path);
        if ($raw === false) {
            return [];
        }
        $data = json_decode($raw, true);
        if (!is_array($data)) {
            return [];
        }
        $cutoff = time() - self::WINDOW_SECONDS;
        return array_values(array_filter($data, static fn($ts) => is_int($ts) && $ts >= $cutoff));
    }

    public static function remainingLockSeconds(string $ip, string $identifier): int
    {
        $key = strtolower(trim($ip)) . '|' . strtolower(trim($identifier));
        $attempts = self::readAttempts(self::storagePath($key));
        if (count($attempts) < self::MAX_ATTEMPTS) {
            return 0;
        }
        $oldest = (int)$attempts[0];
        return max(1, ($oldest + self::WINDOW_SECONDS) - time());
    }

    public static function recordFailure(string $ip, string $identifier): void
    {
        $key = strtolower(trim($ip)) . '|' . strtolower(trim($identifier));
        $path = self::storagePath($key);
        $attempts = self::readAttempts($path);
        $attempts[] = time();
        @file_put_contents($path, json_encode($attempts), LOCK_EX);
    }

    public static function clear(string $ip, string $identifier): void
    {
        $key = strtolower(trim($ip)) . '|' . strtolower(trim($identifier));
        $path = self::storagePath($key);
        if (is_file($path)) {
            @unlink($path);
        }
    }
}

/** Helper validasi & penyimpanan bukti kepemilikan STNK dalam format PDF. */
class StnkUploadHelper
{
    public const MAX_SIZE_BYTES = 5242880; // 5 MB

    public static function validatePdfFile(string $tmpPath, string $originalName, int $size): void
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if ($ext !== 'pdf') {
            throw new InvalidArgumentException('Bukti STNK wajib berupa file PDF (.pdf).');
        }
        if ($size <= 0) {
            throw new InvalidArgumentException('File PDF STNK kosong atau rusak.');
        }
        if ($size > self::MAX_SIZE_BYTES) {
            throw new InvalidArgumentException('Ukuran file PDF STNK maksimal 5 MB.');
        }
        if ($tmpPath === '' || !is_file($tmpPath)) {
            throw new InvalidArgumentException('File PDF STNK tidak ditemukan.');
        }
        $fh = fopen($tmpPath, 'rb');
        $head = $fh ? fread($fh, 5) : '';
        if ($fh) {
            fclose($fh);
        }
        if ($head !== '%PDF-') {
            throw new InvalidArgumentException('File yang diunggah bukan dokumen PDF yang valid.');
        }
    }

    public static function storeStnkPdf(array $file, string $baseDir): string
    {
        $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) {
            throw new InvalidArgumentException('Bukti scan STNK (PDF) wajib diunggah.');
        }
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            throw new InvalidArgumentException('Ukuran file PDF STNK melebihi batas maksimal 5 MB.');
        }
        if ($err !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Gagal mengunggah file STNK PDF (kode ' . $err . ').');
        }

        $tmpPath = (string)($file['tmp_name'] ?? '');
        $originalName = (string)($file['name'] ?? '');
        $size = (int)($file['size'] ?? 0);

        self::validatePdfFile($tmpPath, $originalName, $size);

        $uploadDir = rtrim($baseDir, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'stnk';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
            throw new RuntimeException('Direktori penyimpanan STNK tidak dapat dibuat.');
        }

        $filename = 'stnk_' . bin2hex(random_bytes(16)) . '.pdf';
        $target = $uploadDir . DIRECTORY_SEPARATOR . $filename;

        if (!is_uploaded_file($tmpPath) || !move_uploaded_file($tmpPath, $target)) {
            throw new RuntimeException('Gagal menyimpan file PDF STNK ke server.');
        }

        return 'uploads/stnk/' . $filename;
    }

    public static function deleteStoredFile(?string $relativePath, string $baseDir): void
    {
        if (!$relativePath || $relativePath === 'uploads/stnk/sample_stnk_demo.pdf') {
            return;
        }
        $stnkDir = realpath(rtrim($baseDir, '/\\') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'stnk');
        if ($stnkDir === false) {
            return;
        }
        $candidate = realpath(rtrim($baseDir, '/\\') . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $relativePath));
        if ($candidate !== false && strpos($candidate, $stnkDir . DIRECTORY_SEPARATOR) === 0 && is_file($candidate)) {
            @unlink($candidate);
        }
    }
}

class ParkingService
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function logActivity(?int $userId, string $action, string $description, string $entityType = '', ?int $entityId = null): void
    {
        $ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
        $stmt = $this->pdo->prepare(
            'INSERT INTO activity_logs (user_id, action, description, entity_type, entity_id, ip_address, user_agent) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId && $userId > 0 ? $userId : null,
            $action,
            $description,
            $entityType !== '' ? $entityType : null,
            $entityId,
            $ip !== '' ? $ip : null,
            $ua !== '' ? $ua : null,
        ]);
    }

    private function insertQrCode(int $recordId, string $token, ?int $generatedBy): void
    {
        $stmt = $this->pdo->prepare(
            "INSERT INTO qr_codes (parking_record_id, token, generated_by, generated_at, status) VALUES (?, ?, ?, NOW(), 'aktif')"
        );
        $stmt->execute([$recordId, $token, $generatedBy && $generatedBy > 0 ? $generatedBy : null]);
    }

    private function expireQrCodes(int $recordId): void
    {
        $stmt = $this->pdo->prepare(
            "UPDATE qr_codes SET status = 'kedaluwarsa', expired_at = NOW() WHERE parking_record_id = ? AND status = 'aktif'"
        );
        $stmt->execute([$recordId]);
    }

    private function formatDuration(int $seconds): string
    {
        if ($seconds < 0) {
            $seconds = 0;
        }
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        if ($hours > 0) {
            return $hours . ' jam ' . $minutes . ' menit';
        }
        if ($minutes > 0) {
            return $minutes . ' menit';
        }
        return $seconds . ' detik';
    }

    /** Menyimpan sesi parkir baru secara atomik; otomatis menautkan vehicle_id jika nopol terdaftar. */
    public function registerEntry(ParkingRecord $record, ?int $vehicleId = null): string
    {
        if (!$record->isValid()) {
            throw new InvalidArgumentException('Nomor polisi (3–15 karakter huruf/angka), nama pengendara, dan jenis kendaraan wajib diisi dengan benar.');
        }

        $vehicle = $record->getVehicle();
        $plate = $vehicle->getPlateNumber();
        $areaId = $record->getParkingAreaId();

        $this->pdo->beginTransaction();
        try {
            $check = $this->pdo->prepare('SELECT id FROM parking_records WHERE plate_number = ? AND exit_time IS NULL LIMIT 1 FOR UPDATE');
            $check->execute([$plate]);
            if ($check->fetch()) {
                throw new DomainException('Kendaraan dengan nomor polisi ini masih tercatat berada di area kampus.');
            }

            if ($areaId !== null) {
                $areaStmt = $this->pdo->prepare('SELECT id, area_name, allowed_vehicle_type, is_active FROM parking_areas WHERE id = ? LIMIT 1');
                $areaStmt->execute([$areaId]);
                $areaRow = $areaStmt->fetch();
                if (!$areaRow || (int)$areaRow['is_active'] !== 1) {
                    throw new InvalidArgumentException('Area parkir yang dipilih tidak tersedia atau nonaktif.');
                }
                if ($areaRow['allowed_vehicle_type'] !== 'Semua' && $areaRow['allowed_vehicle_type'] !== $vehicle->getLabel()) {
                    throw new DomainException('Area parkir ' . $areaRow['area_name'] . ' hanya diperuntukkan bagi kendaraan jenis ' . $areaRow['allowed_vehicle_type'] . '.');
                }
            }

            if ($vehicleId === null) {
                $findVehicle = $this->pdo->prepare('SELECT id FROM vehicles WHERE plate_number = ? LIMIT 1');
                $findVehicle->execute([$plate]);
                $vRow = $findVehicle->fetch();
                if ($vRow) {
                    $vehicleId = (int)$vRow['id'];
                }
            }

            $token = bin2hex(random_bytes(32));
            $stmt = $this->pdo->prepare(
                'INSERT INTO parking_records (vehicle_id, parking_area_id, plate_number, vehicle_type, owner_name, purpose, entry_time, recorded_by, qr_token) VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, ?)'
            );
            $stmt->execute([
                $vehicleId,
                $areaId,
                $plate,
                $vehicle->getLabel(),
                $vehicle->getOwnerName(),
                $record->getPurpose(),
                $record->getRecordedBy(),
                $token,
            ]);

            $recordId = (int)$this->pdo->lastInsertId();
            $this->insertQrCode($recordId, $token, $record->getRecordedBy());
            $this->logActivity(
                $record->getRecordedBy(),
                'manual_entry',
                'Pencatatan manual kendaraan masuk: ' . $plate,
                'parking_records',
                $recordId
            );
            $this->pdo->commit();

            return $token;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Mengembalikan true hanya jika sesi aktif berhasil ditutup. */
    public function registerExit(int $recordId, ?int $staffUserId = null): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE parking_records SET exit_time = NOW(), exit_recorded_by = ? WHERE id = ? AND exit_time IS NULL'
        );
        $stmt->execute([$staffUserId && $staffUserId > 0 ? $staffUserId : null, $recordId]);
        if ($stmt->rowCount() !== 1) {
            return false;
        }

        $this->expireQrCodes($recordId);
        $this->logActivity(
            $staffUserId,
            'manual_exit',
            'Pencatatan kendaraan keluar untuk sesi #' . $recordId,
            'parking_records',
            $recordId
        );

        return true;
    }

    /** Mendaftarkan kendaraan pribadi mahasiswa/dosen beserta bukti STNK PDF (menunggu approval admin). */
    public function registerVehicle(
        int $ownerUserId,
        string $ownerName,
        string $plate,
        string $vehicleType,
        string $brand,
        string $model,
        string $color,
        string $notes = '',
        string $stnkFile = ''
    ): array {
        $normalizedPlate = normalizePlate($plate);
        $vehicle = VehicleFactory::create($vehicleType, $normalizedPlate, $ownerName);
        if ($ownerUserId <= 0 || $vehicle === null || !$vehicle->isValid()) {
            throw new InvalidArgumentException('Nomor polisi (3–15 karakter huruf/angka) dan jenis kendaraan wajib diisi dengan benar.');
        }
        $brand = mb_substr(trim($brand), 0, 60);
        $model = mb_substr(trim($model), 0, 60);
        $color = mb_substr(trim($color), 0, 40);
        $notes = mb_substr(trim($notes), 0, 255);
        if ($brand === '') {
            throw new InvalidArgumentException('Merk kendaraan wajib diisi.');
        }
        if ($color === '') {
            throw new InvalidArgumentException('Warna kendaraan wajib diisi.');
        }
        $stnkFile = trim($stnkFile);
        if ($stnkFile === '') {
            throw new InvalidArgumentException('Bukti scan STNK (PDF) wajib diunggah.');
        }

        $dup = $this->pdo->prepare('SELECT id FROM vehicles WHERE plate_number = ? LIMIT 1');
        $dup->execute([$normalizedPlate]);
        if ($dup->fetch()) {
            throw new DomainException('Nomor polisi ' . $normalizedPlate . ' sudah terdaftar pada sistem.');
        }

        $passToken = bin2hex(random_bytes(32));

        $stmt = $this->pdo->prepare(
            "INSERT INTO vehicles (plate_number, vehicle_type, owner_name, owner_user_id, pass_token, color, brand, model, notes, stnk_file, approval_status, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 1)"
        );
        $stmt->execute([
            $normalizedPlate,
            $vehicle->getLabel(),
            trim($ownerName),
            $ownerUserId,
            $passToken,
            $color !== '' ? $color : null,
            $brand !== '' ? $brand : null,
            $model !== '' ? $model : null,
            $notes !== '' ? $notes : null,
            $stnkFile,
        ]);

        $vehicleId = (int)$this->pdo->lastInsertId();
        $this->logActivity(
            $ownerUserId,
            'register_vehicle',
            'Registrasi kendaraan baru ' . $normalizedPlate . ' (' . $vehicle->getLabel() . ') menunggu approval STNK',
            'vehicles',
            $vehicleId
        );

        return [
            'id' => $vehicleId,
            'plate_number' => $normalizedPlate,
            'vehicle_type' => $vehicle->getLabel(),
            'owner_name' => trim($ownerName),
            'owner_user_id' => $ownerUserId,
            'pass_token' => $passToken,
            'stnk_file' => $stnkFile,
            'approval_status' => 'pending',
            'color' => $color,
            'brand' => $brand,
            'model' => $model,
            'notes' => $notes,
        ];
    }

    /** Menyetujui pengajuan kendaraan & mengaktifkan QR Pass oleh admin. */
    public function approveVehicle(int $vehicleId, int $adminUserId): void
    {
        $stmt = $this->pdo->prepare('SELECT id, plate_number, pass_token, stnk_file FROM vehicles WHERE id = ? LIMIT 1');
        $stmt->execute([$vehicleId]);
        $vehicle = $stmt->fetch();
        if (!$vehicle) {
            throw new DomainException('Data kendaraan tidak ditemukan.');
        }

        $token = $vehicle['pass_token'] ?: bin2hex(random_bytes(32));
        $upd = $this->pdo->prepare(
            "UPDATE vehicles SET approval_status = 'approved', approved_by = ?, approved_at = NOW(), rejection_reason = NULL, pass_token = ?, is_active = 1 WHERE id = ?"
        );
        $upd->execute([$adminUserId, $token, $vehicleId]);

        $this->logActivity(
            $adminUserId,
            'approve_vehicle',
            'Menyetujui STNK & mengaktifkan QR Pass kendaraan ' . $vehicle['plate_number'],
            'vehicles',
            $vehicleId
        );
    }

    /** Menolak pengajuan kendaraan beserta alasan penolakan oleh admin. */
    public function rejectVehicle(int $vehicleId, int $adminUserId, string $reason): void
    {
        $reason = substr(trim($reason), 0, 255);
        if ($reason === '') {
            throw new InvalidArgumentException('Alasan penolakan wajib diisi.');
        }

        $stmt = $this->pdo->prepare('SELECT id, plate_number FROM vehicles WHERE id = ? LIMIT 1');
        $stmt->execute([$vehicleId]);
        $vehicle = $stmt->fetch();
        if (!$vehicle) {
            throw new DomainException('Data kendaraan tidak ditemukan.');
        }

        $upd = $this->pdo->prepare(
            "UPDATE vehicles SET approval_status = 'rejected', approved_by = ?, approved_at = NOW(), rejection_reason = ? WHERE id = ?"
        );
        $upd->execute([$adminUserId, $reason, $vehicleId]);

        $this->logActivity(
            $adminUserId,
            'reject_vehicle',
            'Menolak STNK kendaraan ' . $vehicle['plate_number'] . ': ' . $reason,
            'vehicles',
            $vehicleId
        );
    }

    /** Mengunggah ulang bukti STNK PDF untuk kendaraan yang ditolak agar ditinjau ulang admin. */
    public function resubmitVehicleStnk(int $vehicleId, int $ownerUserId, string $newStnkFile): void
    {
        $newStnkFile = trim($newStnkFile);
        if ($newStnkFile === '') {
            throw new InvalidArgumentException('File STNK PDF baru wajib diunggah.');
        }

        $stmt = $this->pdo->prepare('SELECT id, owner_user_id, plate_number, approval_status FROM vehicles WHERE id = ? LIMIT 1');
        $stmt->execute([$vehicleId]);
        $vehicle = $stmt->fetch();
        if (!$vehicle || (int)$vehicle['owner_user_id'] !== $ownerUserId) {
            throw new DomainException('Kendaraan tidak ditemukan atau bukan milik akun Anda.');
        }
        if (!in_array((string)$vehicle['approval_status'], ['rejected', 'pending'], true)) {
            throw new DomainException('STNK kendaraan yang sudah disetujui tidak perlu diunggah ulang.');
        }

        $upd = $this->pdo->prepare(
            "UPDATE vehicles SET stnk_file = ?, approval_status = 'pending', approved_by = NULL, approved_at = NULL, rejection_reason = NULL WHERE id = ?"
        );
        $upd->execute([$newStnkFile, $vehicleId]);

        $this->logActivity(
            $ownerUserId,
            'resubmit_stnk',
            'Mengunggah ulang STNK PDF untuk kendaraan ' . $vehicle['plate_number'],
            'vehicles',
            $vehicleId
        );
    }

    /** Menerbitkan ulang token QR Pass kendaraan jika hilang atau bocor. */
    public function regenerateVehiclePassToken(int $vehicleId, int $actorUserId, bool $isAdmin = false): string
    {
        $stmt = $this->pdo->prepare('SELECT id, owner_user_id, plate_number, approval_status FROM vehicles WHERE id = ? LIMIT 1');
        $stmt->execute([$vehicleId]);
        $vehicle = $stmt->fetch();
        if (!$vehicle) {
            throw new DomainException('Data kendaraan tidak ditemukan.');
        }
        if (!$isAdmin && (int)$vehicle['owner_user_id'] !== $actorUserId) {
            throw new DomainException('Anda tidak memiliki hak untuk memperbarui QR Pass kendaraan ini.');
        }
        if (!$isAdmin && ($vehicle['approval_status'] ?? 'pending') !== 'approved') {
            throw new DomainException('QR Pass belum dapat diperbarui sebelum kendaraan disetujui admin.');
        }

        $newToken = bin2hex(random_bytes(32));
        $upd = $this->pdo->prepare('UPDATE vehicles SET pass_token = ? WHERE id = ?');
        $upd->execute([$newToken, $vehicleId]);

        $this->logActivity(
            $actorUserId,
            'regenerate_pass_token',
            'Reset QR Pass untuk kendaraan ' . $vehicle['plate_number'],
            'vehicles',
            $vehicleId
        );

        return $newToken;
    }

    /**
     * Algoritma Smart Auto-Entry / Auto-Exit berbasis QR Pass permanen mahasiswa & dosen.
     * Petugas cukup memindai QR tanpa mengetik nomor polisi sama sekali.
     */
    public function processPassScan(string $passToken, int $staffUserId, int $cooldownSeconds = 20, ?int $parkingAreaId = null, string $gateMode = 'auto'): array
    {
        if (!in_array($gateMode, ['auto', 'entry', 'exit'], true)) {
            $gateMode = 'auto';
        }
        if (!preg_match('/^[a-f0-9]{64}$/', $passToken)) {
            throw new InvalidArgumentException('Token QR Pass tidak valid.');
        }
        if ($staffUserId <= 0) {
            throw new InvalidArgumentException('Akun petugas tidak valid.');
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'SELECT v.id AS vehicle_id, v.plate_number, v.vehicle_type, v.owner_name, v.owner_user_id,
                        v.color, v.brand, v.model, v.approval_status, v.rejection_reason, v.is_active AS vehicle_active,
                        u.full_name, u.role, u.identity_number, u.faculty, u.study_program, u.department, u.is_active AS user_active
                 FROM vehicles v
                 JOIN users u ON u.id = v.owner_user_id
                 WHERE v.pass_token = ?
                 LIMIT 1
                 FOR UPDATE'
            );
            $stmt->execute([$passToken]);
            $v = $stmt->fetch();

            if (!$v) {
                throw new DomainException('QR Pass kendaraan tidak terdaftar di sistem.');
            }
            if ((int)$v['vehicle_active'] !== 1) {
                throw new DomainException('QR Pass kendaraan ini sedang dinonaktifkan.');
            }
            if ((int)$v['user_active'] !== 1) {
                throw new DomainException('Akun pemilik kendaraan sedang dinonaktifkan.');
            }
            $approvalStatus = (string)($v['approval_status'] ?? 'pending');
            if ($approvalStatus === 'pending') {
                throw new DomainException('QR Pass belum aktif. Bukti STNK kendaraan ini masih menunggu persetujuan admin.');
            }
            if ($approvalStatus === 'rejected') {
                $reason = trim((string)($v['rejection_reason'] ?? ''));
                throw new DomainException('QR Pass ditolak oleh admin.' . ($reason !== '' ? ' Alasan: ' . $reason : ' Silakan unggah ulang STNK PDF.'));
            }
            if ($approvalStatus !== 'approved') {
                throw new DomainException('QR Pass kendaraan belum disetujui admin.');
            }

            $ownerAccount = UserAccountFactory::create((int)$v['owner_user_id'], (string)$v['full_name'], (string)$v['role']);
            $brandModel = trim(((string)($v['brand'] ?? '')) . ' ' . ((string)($v['model'] ?? '')));
            if ($brandModel === '') {
                $brandModel = '—';
            }

            $activeStmt = $this->pdo->prepare(
                'SELECT id, entry_time, TIMESTAMPDIFF(SECOND, entry_time, NOW()) AS elapsed_seconds
                 FROM parking_records
                 WHERE (vehicle_id = ? OR plate_number = ?) AND exit_time IS NULL
                 ORDER BY id DESC
                 LIMIT 1
                 FOR UPDATE'
            );
            $activeStmt->execute([(int)$v['vehicle_id'], $v['plate_number']]);
            $active = $activeStmt->fetch();

            $nowDisplay = date('Y-m-d H:i:s');

            if ($gateMode === 'entry' && $active) {
                throw new DomainException(
                    'Mode Pos Masuk: Kendaraan ' . $v['plate_number'] . ' sudah tercatat berada di dalam kampus sejak '
                    . date('d/m/Y H:i', strtotime((string)$active['entry_time']))
                    . '. Pindai di Pos Keluar untuk mencatat keluar.'
                );
            }

            if ($gateMode === 'exit' && !$active) {
                throw new DomainException(
                    'Mode Pos Keluar: Kendaraan ' . $v['plate_number'] . ' belum tercatat masuk area kampus. Pindai di Pos Masuk terlebih dahulu.'
                );
            }

            if (!$active) {
                if ($cooldownSeconds > 0) {
                    $recentExitStmt = $this->pdo->prepare(
                        'SELECT TIMESTAMPDIFF(SECOND, exit_time, NOW()) AS since_exit
                         FROM parking_records
                         WHERE (vehicle_id = ? OR plate_number = ?) AND exit_time IS NOT NULL
                         ORDER BY exit_time DESC, id DESC
                         LIMIT 1'
                    );
                    $recentExitStmt->execute([(int)$v['vehicle_id'], $v['plate_number']]);
                    $recentExit = $recentExitStmt->fetch();
                    if ($recentExit && $recentExit['since_exit'] !== null) {
                        $sinceExit = (int)$recentExit['since_exit'];
                        if ($sinceExit >= 0 && $sinceExit < $cooldownSeconds) {
                            $wait = $cooldownSeconds - $sinceExit;
                            throw new DomainException('Pindai ganda terdeteksi. Kendaraan ' . $v['plate_number'] . ' baru saja dicatat keluar; tunggu ' . $wait . ' detik untuk scan masuk kembali.');
                        }
                    }
                }

                $validAreaId = ($parkingAreaId !== null && $parkingAreaId > 0) ? $parkingAreaId : null;
                $sessionToken = bin2hex(random_bytes(32));
                $purpose = $ownerAccount->getDefaultPurpose();
                $ins = $this->pdo->prepare(
                    'INSERT INTO parking_records (vehicle_id, parking_area_id, plate_number, vehicle_type, owner_name, purpose, entry_time, recorded_by, qr_token)
                     VALUES (?, ?, ?, ?, ?, ?, NOW(), ?, ?)'
                );
                $ins->execute([
                    (int)$v['vehicle_id'],
                    $validAreaId,
                    $v['plate_number'],
                    $v['vehicle_type'],
                    $v['full_name'],
                    $purpose,
                    $staffUserId,
                    $sessionToken,
                ]);
                $recordId = (int)$this->pdo->lastInsertId();
                $this->insertQrCode($recordId, $sessionToken, $staffUserId);
                $this->logActivity(
                    $staffUserId,
                    'scan_pass_entry',
                    'Auto Check-In via QR Pass: ' . $v['plate_number'] . ' (' . $v['full_name'] . ')',
                    'parking_records',
                    $recordId
                );
                $this->pdo->commit();

                return [
                    'action' => 'entry',
                    'message' => 'MASUK TERCATAT OTOMATIS — Kendaraan ' . $v['plate_number'] . ' milik ' . $v['full_name'] . ' berhasil masuk area kampus.',
                    'vehicle' => [
                        'Status Akses' => 'MASUK (Auto Check-In)',
                        'Nomor Polisi' => $v['plate_number'],
                        'Jenis Kendaraan' => $v['vehicle_type'],
                        'Merk / Model' => $brandModel,
                        'Warna' => $v['color'] ?: '—',
                        'Nama Pemilik' => $v['full_name'],
                        'Peran' => $ownerAccount->getLabel(),
                        'NIM / NIDN' => $v['identity_number'] ?: '—',
                        'Fakultas' => $v['faculty'] ?: '—',
                        'Program Studi' => $v['study_program'] ?: ($v['department'] ?: '—'),
                        'Waktu Masuk' => $nowDisplay,
                        'Waktu Keluar' => 'Sedang parkir di kampus',
                        'Durasi Parkir' => 'Baru masuk',
                    ],
                ];
            }

            $elapsed = (int)($active['elapsed_seconds'] ?? 0);
            if ($cooldownSeconds > 0 && $elapsed < $cooldownSeconds) {
                $wait = $cooldownSeconds - $elapsed;
                throw new DomainException('Pindai ganda terdeteksi. Kendaraan ' . $v['plate_number'] . ' baru saja dicatat masuk; tunggu ' . $wait . ' detik untuk scan keluar.');
            }

            $upd = $this->pdo->prepare(
                'UPDATE parking_records SET exit_time = NOW(), exit_recorded_by = ? WHERE id = ? AND exit_time IS NULL'
            );
            $upd->execute([$staffUserId, (int)$active['id']]);
            if ($upd->rowCount() !== 1) {
                throw new DomainException('Sesi parkir sudah diproses oleh petugas lain.');
            }

            $this->expireQrCodes((int)$active['id']);
            $this->logActivity(
                $staffUserId,
                'scan_pass_exit',
                'Auto Check-Out via QR Pass: ' . $v['plate_number'] . ' (' . $v['full_name'] . ')',
                'parking_records',
                (int)$active['id']
            );
            $this->pdo->commit();

            return [
                'action' => 'exit',
                'message' => 'KELUAR TERCATAT OTOMATIS — Kendaraan ' . $v['plate_number'] . ' milik ' . $v['full_name'] . ' telah keluar kampus.',
                'vehicle' => [
                    'Status Akses' => 'KELUAR (Auto Check-Out)',
                    'Nomor Polisi' => $v['plate_number'],
                    'Jenis Kendaraan' => $v['vehicle_type'],
                    'Merk / Model' => $brandModel,
                    'Warna' => $v['color'] ?: '—',
                    'Nama Pemilik' => $v['full_name'],
                    'Peran' => $ownerAccount->getLabel(),
                    'NIM / NIDN' => $v['identity_number'] ?: '—',
                    'Fakultas' => $v['faculty'] ?: '—',
                    'Program Studi' => $v['study_program'] ?: ($v['department'] ?: '—'),
                    'Waktu Masuk' => $active['entry_time'],
                    'Waktu Keluar' => $nowDisplay,
                    'Durasi Parkir' => $this->formatDuration($elapsed),
                ],
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Memvalidasi email kampus identik sesuai peran mahasiswa (@mhs.ubpkarawang.ac.id) atau dosen (@ubpkarawang.ac.id). */
    public function validateCampusEmail(string $email, string $role): string
    {
        $email = strtolower(trim($email));
        if (!in_array($role, ['mahasiswa', 'dosen'], true)) {
            throw new InvalidArgumentException('Pendaftaran mandiri hanya tersedia untuk peran Mahasiswa atau Dosen.');
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Format alamat email tidak valid.');
        }
        $parts = explode('@', $email, 2);
        $local = $parts[0] ?? '';
        $domain = $parts[1] ?? '';

        if ($local === '') {
            throw new InvalidArgumentException('Format alamat email tidak valid.');
        }

        if ($role === 'mahasiswa' && $domain !== 'mhs.ubpkarawang.ac.id') {
            throw new InvalidArgumentException('Mahasiswa wajib menggunakan email kampus dengan format nama@mhs.ubpkarawang.ac.id.');
        }
        if ($role === 'dosen' && $domain !== 'ubpkarawang.ac.id') {
            throw new InvalidArgumentException('Dosen wajib menggunakan email kampus dengan format nama@ubpkarawang.ac.id.');
        }

        return $email;
    }

    private function generateUniqueUsername(string $email, string $fallbackPrefix): string
    {
        $local = explode('@', $email, 2)[0] ?? $fallbackPrefix;
        $base = preg_replace('/[^A-Za-z0-9._-]+/', '', $local) ?? '';
        if (strlen($base) < 3) {
            $base = $fallbackPrefix . '_' . bin2hex(random_bytes(2));
        }
        $base = substr($base, 0, 42);

        $candidate = $base;
        $suffix = 1;
        $stmt = $this->pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        while (true) {
            $stmt->execute([$candidate]);
            if (!$stmt->fetch()) {
                return $candidate;
            }
            $candidate = substr($base, 0, 42) . $suffix;
            $suffix++;
        }
    }

    /**
     * Pendaftaran mandiri Mahasiswa/Dosen beserta identitas, alamat, dan kendaraan pertama.
     * Menjalankan insert user + kendaraan + QR Pass dalam satu transaksi atomik.
     */
    public function registerMemberWithVehicle(array $data): array
    {
        $role = trim((string)($data['role'] ?? ''));
        $email = $this->validateCampusEmail((string)($data['email'] ?? ''), $role);

        $fullName = trim((string)($data['full_name'] ?? ''));
        $identityNumber = trim((string)($data['identity_number'] ?? ''));
        $academic = CampusCatalog::validate(
            (string)($data['faculty'] ?? ''),
            (string)($data['study_program'] ?? '')
        );
        $faculty = $academic['faculty'];
        $studyProgram = $academic['study_program'];
        $department = substr($studyProgram . ' · ' . $faculty, 0, 100);
        $phone = trim((string)($data['phone'] ?? ''));
        $address = trim((string)($data['address'] ?? ''));
        $password = (string)($data['password'] ?? '');
        $passwordConfirm = (string)($data['password_confirm'] ?? '');

        $plate = normalizePlate((string)($data['plate_number'] ?? ''));
        $vehicleType = trim((string)($data['vehicle_type'] ?? ''));
        $brand = trim((string)($data['brand'] ?? ''));
        $model = trim((string)($data['model'] ?? ''));
        $color = trim((string)($data['color'] ?? ''));
        $stnkFile = trim((string)($data['stnk_file'] ?? ''));

        if ($fullName === '' || mb_strlen($fullName) > 100) {
            throw new InvalidArgumentException('Nama lengkap wajib diisi (maksimal 100 karakter).');
        }
        if (!preg_match('/^[A-Za-z0-9.-]{5,30}$/', $identityNumber)) {
            $idLabel = $role === 'dosen' ? 'NIDN' : 'NIM';
            throw new InvalidArgumentException($idLabel . ' wajib diisi (5–30 karakter huruf/angka).');
        }
        if (!preg_match('/^[0-9+\-\s()]{9,20}$/', $phone)) {
            throw new InvalidArgumentException('Nomor HP / WhatsApp wajib diisi dengan format angka yang valid (9–20 karakter).');
        }
        if ($address === '') {
            throw new InvalidArgumentException('Alamat lengkap wajib diisi.');
        }
        if (strlen($password) < 8) {
            throw new InvalidArgumentException('Kata sandi minimal 8 karakter.');
        }
        if ($password !== $passwordConfirm) {
            throw new InvalidArgumentException('Konfirmasi kata sandi tidak sama.');
        }

        $vehicleObj = VehicleFactory::create($vehicleType, $plate, $fullName);
        if ($vehicleObj === null || !$vehicleObj->isValid()) {
            throw new InvalidArgumentException('Nomor polisi (3–15 karakter huruf/angka) dan jenis kendaraan wajib diisi dengan benar.');
        }
        if ($brand === '' || mb_strlen($brand) > 60) {
            throw new InvalidArgumentException('Merk kendaraan wajib diisi (maksimal 60 karakter).');
        }
        if ($color === '' || mb_strlen($color) > 40) {
            throw new InvalidArgumentException('Warna kendaraan wajib diisi (maksimal 40 karakter).');
        }
        if ($stnkFile === '') {
            throw new InvalidArgumentException('Bukti scan STNK (PDF) wajib diunggah.');
        }

        $roleId = $role === 'dosen' ? 4 : 3;
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        $this->pdo->beginTransaction();
        try {
            $chkEmail = $this->pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $chkEmail->execute([$email]);
            if ($chkEmail->fetch()) {
                throw new DomainException('Email ' . $email . ' sudah terdaftar. Silakan masuk melalui halaman login.');
            }

            $chkId = $this->pdo->prepare('SELECT id FROM users WHERE identity_number = ? LIMIT 1');
            $chkId->execute([$identityNumber]);
            if ($chkId->fetch()) {
                $idLabel = $role === 'dosen' ? 'NIDN' : 'NIM';
                throw new DomainException($idLabel . ' ' . $identityNumber . ' sudah terdaftar di sistem.');
            }

            $chkPlate = $this->pdo->prepare('SELECT id FROM vehicles WHERE plate_number = ? LIMIT 1');
            $chkPlate->execute([$plate]);
            if ($chkPlate->fetch()) {
                throw new DomainException('Nomor polisi ' . $plate . ' sudah terdaftar pada sistem.');
            }

            $username = $this->generateUniqueUsername($email, $role === 'dosen' ? 'dosen' : 'mhs');

            $insUser = $this->pdo->prepare(
                'INSERT INTO users (role_id, full_name, username, identity_number, faculty, study_program, department, password_hash, role, phone, address, email, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
            );
            $insUser->execute([
                $roleId,
                $fullName,
                $username,
                $identityNumber,
                $faculty,
                $studyProgram,
                $department,
                $passwordHash,
                $role,
                $phone,
                $address,
                $email,
            ]);
            $userId = (int)$this->pdo->lastInsertId();

            $passToken = bin2hex(random_bytes(32));
            $insVehicle = $this->pdo->prepare(
                "INSERT INTO vehicles (plate_number, vehicle_type, owner_name, owner_user_id, pass_token, color, brand, model, stnk_file, approval_status, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 1)"
            );
            $insVehicle->execute([
                $plate,
                $vehicleObj->getLabel(),
                $fullName,
                $userId,
                $passToken,
                $color,
                $brand,
                $model !== '' ? substr($model, 0, 60) : null,
                $stnkFile,
            ]);
            $vehicleId = (int)$this->pdo->lastInsertId();

            $this->logActivity(
                $userId,
                'register_member',
                'Pendaftaran akun ' . $role . ' (' . $email . ') & kendaraan ' . $plate . ' menunggu approval STNK',
                'users',
                $userId
            );

            $this->pdo->commit();

            return [
                'user_id' => $userId,
                'full_name' => $fullName,
                'username' => $username,
                'email' => $email,
                'identity_number' => $identityNumber,
                'faculty' => $faculty,
                'study_program' => $studyProgram,
                'department' => $department,
                'role' => $role,
                'vehicle_id' => $vehicleId,
                'plate_number' => $plate,
                'pass_token' => $passToken,
                'stnk_file' => $stnkFile,
                'approval_status' => 'pending',
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
