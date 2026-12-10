<?php

namespace App\Console\Commands;

use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class DemoResetCommand extends Command
{
    protected $signature = 'demo:reset {--force : Bỏ qua xác nhận tương tác}';

    protected $description = 'Backup MySQL rồi reset DB + chạy migrate:fresh --seed, DemoSeeder và permissions:sync';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('TỪ CHỐI CHẠY: APP_ENV đang là production!');
            return self::FAILURE;
        }

        $dbName = config('database.connections.mysql.database');
        if (!$this->option('force')) {
            if (!$this->confirm("XÁC NHẬN reset toàn bộ DB [{$dbName}] và nạp lại dữ liệu Demo? Dữ liệu hiện tại sẽ được backup trước.")) {
                $this->warn('Đã hủy thao tác demo:reset.');
                return self::SUCCESS;
            }
        }

        // 1. Tự động mysqldump backup trước khi reset
        $backupDir = 'E:\\SE447G\\backup';
        if (!File::isDirectory($backupDir)) {
            File::makeDirectory($backupDir, 0755, true);
        }

        $backupFile = $backupDir . DIRECTORY_SEPARATOR . "demo_reset_{$dbName}_" . date('Ymd_His') . '.sql';
        $mysqldump  = is_file('C:\\xampp\\mysql\\bin\\mysqldump.exe')
            ? '"C:\\xampp\\mysql\\bin\\mysqldump.exe"'
            : 'mysqldump';

        $host = config('database.connections.mysql.host', '127.0.0.1');
        $port = config('database.connections.mysql.port', '3306');
        $user = config('database.connections.mysql.username', 'root');
        $pass = (string) config('database.connections.mysql.password', '');
        $passArg = $pass !== '' ? (' -p' . escapeshellarg($pass)) : '';

        $cmd = sprintf(
            '%s -h %s -P %s -u %s%s %s > %s 2>&1',
            $mysqldump,
            escapeshellarg((string) $host),
            escapeshellarg((string) $port),
            escapeshellarg((string) $user),
            $passArg,
            escapeshellarg((string) $dbName),
            escapeshellarg($backupFile)
        );
        $this->info("Đang backup DB [{$dbName}] ra {$backupFile} ...");
        $exitCode = 0;
        $dumpOut = [];
        exec($cmd, $dumpOut, $exitCode);
        if ($exitCode !== 0 || !is_file($backupFile)) {
            $this->error('Backup mysqldump thất bại! Dừng demo:reset để bảo vệ dữ liệu.');
            return self::FAILURE;
        }
        $this->info('Backup hoàn tất (' . filesize($backupFile) . ' bytes).');

        // 2. Reset schema + seed nền tảng + DemoSeeder + permissions:sync
        $this->call('migrate:fresh', ['--seed' => true, '--force' => true]);
        $this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);
        $this->call('permissions:sync');

        // 3. In tóm tắt sau reset
        $soHoaDon = DB::table('hoa_dons')->count();
        $rev7Days = (float) DB::table('hoa_dons')
            ->where('tinh_trang', 1)
            ->where('created_at', '>=', now()->subDays(6)->startOfDay())
            ->sum('tong_tien');
        $monTat = DB::table('san_phams')->where('tinh_trang', 0)->pluck('ten_san_pham')->all();
        $openShifts = DB::table('phien_cas')->where('trang_thai', 1)->count();

        $this->newLine();
        $this->info('=== TÓM TẮT DỮ LIỆU DEMO ===');
        $this->line("- Tổng hóa đơn: {$soHoaDon}");
        $this->line('- Doanh thu 7 ngày gần nhất: ' . number_format($rev7Days, 0, ',', '.') . ' đ');
        $this->line("- Phiên ca đang mở: {$openShifts} (thu ngân tự bấm Mở ca khi demo)");
        $this->line('- Món đang tắt (UC33): ' . (empty($monTat) ? 'Không có' : implode(', ', $monTat)));
        $this->line('- Mật khẩu chung toàn bộ tài khoản demo: ' . DemoSeeder::DEMO_PASSWORD);
        $this->table(
            ['Email / SĐT', 'Tên hiển thị', 'Chức vụ / Vai trò'],
            DB::table('nhan_viens')
                ->join('chuc_vus', 'nhan_viens.id_chuc_vu', '=', 'chuc_vus.id')
                ->where('nhan_viens.email', 'like', '%@demo.coffeehub.local')
                ->orderBy('nhan_viens.id')
                ->get(['nhan_viens.email', 'nhan_viens.ho_va_ten', 'chuc_vus.slug_chuc_vu'])
                ->map(fn ($r) => [$r->email, $r->ho_va_ten, $r->slug_chuc_vu])
                ->all()
        );

        return self::SUCCESS;
    }
}
