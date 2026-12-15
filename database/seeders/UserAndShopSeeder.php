<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserAndShopSeeder extends Seeder
{
    /**
     * Sinh 3.000 người dùng tiếng Việt (gồm 2 admin và các tài khoản thường, có mẫu bị khóa)
     * và 300 gian hàng (đã duyệt, chờ duyệt, từ chối, tạm khóa).
     */
    public function run(): void
    {
        mt_srand(20261215);

        $now = Carbon::now('Asia/Ho_Chi_Minh');
        $passwordHash = Hash::make('MatKhau@123');

        $ho = ['Nguyễn', 'Trần', 'Lê', 'Phạm', 'Hoàng', 'Huỳnh', 'Phan', 'Vũ', 'Võ', 'Đặng', 'Bùi', 'Đỗ', 'Hồ', 'Ngô', 'Dương', 'Lý'];
        $dem = ['Văn', 'Thị', 'Minh', 'Hoàng', 'Đức', 'Thanh', 'Quốc', 'Ngọc', 'Anh', 'Hữu', 'Gia', 'Tuấn', 'Khánh', 'Thảo', 'Phương'];
        $ten = ['An', 'Bình', 'Châu', 'Dũng', 'Dương', 'Giang', 'Hà', 'Hải', 'Hằng', 'Hiếu', 'Hòa', 'Hùng', 'Huy', 'Khanh', 'Khoa', 'Lâm', 'Lan', 'Linh', 'Long', 'Mai', 'Nam', 'Ngân', 'Nghĩa', 'Nhung', 'Phong', 'Phúc', 'Quân', 'Quang', 'Sơn', 'Tâm', 'Thắng', 'Thịnh', 'Thu', 'Trang', 'Trung', 'Tú', 'Tuấn', 'Uyên', 'Việt', 'Vinh', 'Vy', 'Yến'];

        $lockReasons = [
            'Vi phạm chính sách bán hàng giả, hàng nhái nhiều lần',
            'Spam đơn hàng ảo gây ảnh hưởng hệ thống',
            'Sử dụng ngôn từ không phù hợp khi trao đổi với khách',
            'Gian lận mã giảm giá toàn sàn',
        ];

        $users = [
            [
                'name' => 'Quản trị Sàn DT05',
                'email' => 'admin@dt05.vn',
                'password_hash' => $passwordHash,
                'role' => 'admin',
                'locked_at' => null,
                'lock_reason' => null,
                'created_at' => $now->copy()->subDays(180)->format('Y-m-d H:i:s'),
            ],
            [
                'name' => 'Điều hành Hệ thống DT05',
                'email' => 'admin2@dt05.vn',
                'password_hash' => $passwordHash,
                'role' => 'admin',
                'locked_at' => null,
                'lock_reason' => null,
                'created_at' => $now->copy()->subDays(180)->format('Y-m-d H:i:s'),
            ],
        ];

        for ($i = 3; $i <= 3000; $i++) {
            $fullName = $ho[$i % count($ho)] . ' ' . $dem[($i * 3) % count($dem)] . ' ' . $ten[($i * 7) % count($ten)];
            $isLocked = ($i > 2950); // 50 tài khoản cuối bị khóa để kiểm thử UC16/Q11
            $createdAt = $now->copy()->subDays(mt_rand(5, 175))->subMinutes(mt_rand(0, 1400));

            $users[] = [
                'name' => $fullName,
                'email' => sprintf('nguoidung%04d@dt05.vn', $i),
                'password_hash' => $passwordHash,
                'role' => 'user',
                'locked_at' => $isLocked ? $createdAt->copy()->addDays(2)->format('Y-m-d H:i:s') : null,
                'lock_reason' => $isLocked ? $lockReasons[$i % count($lockReasons)] : null,
                'created_at' => $createdAt->format('Y-m-d H:i:s'),
            ];
        }

        foreach (array_chunk($users, 1000) as $chunk) {
            DB::table('users')->insert($chunk);
        }

        // Sinh 300 gian hàng cho các user ID 3..302 (mỗi người tối đa 1 gian hàng - Q01)
        $shopPrefixes = ['Cửa hàng', 'Siêu thị mini', 'Shop', 'Kho sỉ', 'Gian hàng', 'Nhà phân phối', 'Tiệm', 'Xưởng'];
        $shopThemes = ['Gia Dụng Việt', 'Công Nghệ Số', 'Thời Trang Trẻ', 'Phụ Kiện Xanh', 'Sách & Bút', 'Thể Thao 365', 'Mẹ & Bé An Tâm', 'Sắc Đẹp Tự Nhiên', 'Điện Máy Miền Nam', 'Nội Thất Tối Giản', 'Đồ Chơi Trí Tuệ', 'Thực Phẩm Khô'];
        $cities = [
            'Quận 1, TP. Hồ Chí Minh',
            'Quận Cầu Giấy, Hà Nội',
            'Quận Hải Châu, Đà Nẵng',
            'Quận Ninh Kiều, Cần Thơ',
            'TP. Thủ Đức, TP. Hồ Chí Minh',
            'Quận Hai Bà Trưng, Hà Nội',
            'Quận Thanh Xuân, Hà Nội',
            'TP. Biên Hòa, Đồng Nai',
        ];
        $phonePrefixes = ['090', '091', '093', '097', '098', '032', '035', '070', '083'];

        $shops = [];
        for ($s = 1; $s <= 300; $s++) {
            $ownerId = $s + 2; // tránh 2 tài khoản admin (id 1, 2)
            $status = 'da_duyet';
            if ($s > 270 && $s <= 290) {
                $status = 'cho_duyet';
            } elseif ($s > 290) {
                $status = 'tu_choi';
            }
            $isSuspended = ($status === 'da_duyet' && $s <= 10); // 10 gian hàng đã duyệt bị tạm khóa

            $theme = $shopThemes[($s - 1) % count($shopThemes)];
            $prefix = $shopPrefixes[($s - 1) % count($shopPrefixes)];
            $city = $cities[($s - 1) % count($cities)];
            $phone = $phonePrefixes[$s % count($phonePrefixes)] . str_pad((string) (1000000 + $s * 137), 7, '0', STR_PAD_LEFT);

            $shops[] = [
                'owner_id' => $ownerId,
                'name' => sprintf('%s %s #%03d', $prefix, $theme, $s),
                'description' => "Chuyên cung cấp các mặt hàng {$theme} chính hãng, bảo hành đầy đủ và giao hàng toàn quốc.",
                'address' => sprintf('Số %d đường Lê Lợi, %s', 10 + ($s % 190), $city),
                'phone' => substr($phone, 0, 10),
                'status' => $status,
                'is_suspended' => $isSuspended ? 1 : 0,
                'created_at' => $now->copy()->subDays(mt_rand(20, 170))->format('Y-m-d H:i:s'),
            ];
        }

        DB::table('shops')->insert($shops);
    }
}
