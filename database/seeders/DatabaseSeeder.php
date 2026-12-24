<?php

namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Data awal yang sama dengan mock frontend (src/mocks/data/*.json):
 * 4 kategori, 12 menu, 12 meja, 5 akun staf (password: warung123).
 */
class DatabaseSeeder extends Seeder
{
    public function run()
    {
        $now = Carbon::now();
        $stamp = fn (array $rows) => array_map(fn ($r) => $r + ['created_at' => $now, 'updated_at' => $now], $rows);

        $password = Hash::make('warung123');
        DB::table('users')->insert($stamp([
            ['id' => 1, 'name' => 'Uzi', 'email' => 'uzi@contoh.id', 'password' => $password, 'role' => 'owner', 'is_active' => true],
            ['id' => 2, 'name' => 'Rina', 'email' => 'rina@contoh.id', 'password' => $password, 'role' => 'kasir', 'is_active' => true],
            ['id' => 3, 'name' => 'Dimas', 'email' => 'dimas@contoh.id', 'password' => $password, 'role' => 'kasir', 'is_active' => false],
            ['id' => 4, 'name' => 'Sari', 'email' => 'sari@contoh.id', 'password' => $password, 'role' => 'dapur', 'is_active' => true],
            ['id' => 5, 'name' => 'Agus', 'email' => 'agus@contoh.id', 'password' => $password, 'role' => 'dapur', 'is_active' => true],
        ]));

        DB::table('categories')->insert($stamp([
            ['id' => 1, 'name' => 'Makanan', 'sort_order' => 1, 'is_active' => true],
            ['id' => 2, 'name' => 'Minuman', 'sort_order' => 2, 'is_active' => true],
            ['id' => 3, 'name' => 'Camilan', 'sort_order' => 3, 'is_active' => true],
            ['id' => 4, 'name' => 'Menu Musiman', 'sort_order' => 4, 'is_active' => false],
        ]));

        $menu = [
            [1, 1, 'Nasi Goreng Spesial', 'Nasi goreng bumbu rumahan dengan telur ceplok, ayam suwir, acar, dan kerupuk.', 25000, true],
            [2, 1, 'Ayam Geprek Sambal Bawang', 'Ayam krispi, sambal bawang level 1–5', 22000, true],
            [3, 1, 'Mie Goreng Jawa', 'Mie, sawi, telur orak-arik, bawang goreng', 20000, true],
            [4, 1, 'Soto Ayam', 'Kuah kuning, suun, telur rebus', 18000, false],
            [5, 1, 'Nasi Uduk Komplit', 'Ayam goreng, tempe orek, sambal kacang', 23000, true],
            [6, 1, 'Lele Goreng Lalapan', 'Lele, lalapan segar, sambal terasi', 20000, true],
            [7, 2, 'Es Teh Manis', 'Teh melati, gula asli', 5000, true],
            [8, 2, 'Es Jeruk', 'Jeruk peras segar', 8000, true],
            [9, 2, 'Kopi Susu Gula Aren', 'Espresso, susu, gula aren', 15000, true],
            [10, 3, 'Tahu Crispy', 'Tahu goreng tepung, cabai rawit', 10000, true],
            [11, 3, 'Pisang Goreng Keju', 'Pisang kepok, keju parut, susu kental manis', 12000, true],
            [12, 4, 'Es Kelapa Muda', 'Kategori nonaktif, tidak tampil', 12000, true],
        ];
        DB::table('menu_items')->insert($stamp(array_map(fn ($m) => [
            'id' => $m[0], 'category_id' => $m[1], 'name' => $m[2], 'description' => $m[3],
            'price' => $m[4], 'image_path' => null, 'is_available' => $m[5],
        ], $menu)));

        $tables = [
            [1, 'A1', 'k3v9q2m7x1p8w4z6r5t0y2u8i1o3a9s7', 4, true],
            [2, 'A2', 'b7n2c5x8z1v4m6l9k3j0h2g5f8d1s4a7', 4, true],
            [3, 'A3', 'q1w2e3r4t5y6u7i8o9p0a1s2d3f4g5h6', 2, true],
            [4, 'A4', 'z9x8c7v6b5n4m3l2k1j0h9g8f7d6s5a4', 2, true],
            [5, 'A5', 'm4n8b2v6c0x3z7l1k5j9h3g7f1d5s9a2', 4, true],
            [6, 'A6', 'h6g5f4d3s2a1q0w9e8r7t6y5u4i3o2p1', 6, true],
            [7, 'B1', 'p0o9i8u7y6t5r4e3w2q1l0k9j8h7g6f5', 4, true],
            [8, 'B2', 'x5c4v3b2n1m0a9s8d7f6g5h4j3k2l1q0', 4, true],
            [9, 'B3', 'r8t7y6u5i4o3p2a1s0d9f8g7h6j5k4l3', 2, false],
            [10, 'B4', 'w1e2r3t4y5u6i7o8p9a0s1d2f3g4h5j6', 4, true],
            [11, 'C1', 'c3v4b5n6m7a8s9d0f1g2h3j4k5l6q7w8', 8, true],
            [12, 'C2', 'n2m3a4s5d6f7g8h9j0k1l2q3w4e5r6t7', 4, true],
        ];
        DB::table('dining_tables')->insert($stamp(array_map(fn ($t) => [
            'id' => $t[0], 'table_number' => $t[1], 'qr_token' => $t[2], 'capacity' => $t[3], 'is_active' => $t[4],
        ], $tables)));
    }
}
