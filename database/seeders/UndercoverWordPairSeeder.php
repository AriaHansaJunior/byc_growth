<?php

namespace Database\Seeders;

use App\Models\Undercover\UndercoverWordPair;
use Illuminate\Database\Seeder;

class UndercoverWordPairSeeder extends Seeder
{
    /**
     * Built-in Indonesian Word Pair catalog (60 pairs: 20 easy, 20 medium, 20 hard).
     * Idempotent: running multiple times never duplicates built-in pairs.
     */
    public function run(): void
    {
        foreach (self::catalog() as $item) {
            UndercoverWordPair::query()->firstOrCreate(
                [
                    'civilian_word' => $item['civilian_word'],
                    'undercover_word' => $item['undercover_word'],
                    'source_type' => 'built_in',
                ],
                [
                    'category' => $item['category'],
                    'difficulty' => $item['difficulty'],
                    'created_by_user_id' => null,
                    'is_active' => true,
                ]
            );
        }
    }

    /**
     * @return array<int, array{civilian_word: string, undercover_word: string, category: string, difficulty: string}>
     */
    public static function catalog(): array
    {
        return [
            // Makanan & Minuman (10)
            ['civilian_word' => 'Kopi', 'undercover_word' => 'Teh', 'category' => 'Makanan & Minuman', 'difficulty' => 'easy'],
            ['civilian_word' => 'Bakso', 'undercover_word' => 'Soto', 'category' => 'Makanan & Minuman', 'difficulty' => 'easy'],
            ['civilian_word' => 'Roti', 'undercover_word' => 'Biskuit', 'category' => 'Makanan & Minuman', 'difficulty' => 'easy'],
            ['civilian_word' => 'Nasi Goreng', 'undercover_word' => 'Mie Goreng', 'category' => 'Makanan & Minuman', 'difficulty' => 'medium'],
            ['civilian_word' => 'Rendang', 'undercover_word' => 'Semur', 'category' => 'Makanan & Minuman', 'difficulty' => 'medium'],
            ['civilian_word' => 'Es Krim', 'undercover_word' => 'Yogurt', 'category' => 'Makanan & Minuman', 'difficulty' => 'medium'],
            ['civilian_word' => 'Martabak Manis', 'undercover_word' => 'Kue Cubit', 'category' => 'Makanan & Minuman', 'difficulty' => 'medium'],
            ['civilian_word' => 'Espresso', 'undercover_word' => 'Americano', 'category' => 'Makanan & Minuman', 'difficulty' => 'hard'],
            ['civilian_word' => 'Sate Ayam', 'undercover_word' => 'Sate Kambing', 'category' => 'Makanan & Minuman', 'difficulty' => 'hard'],
            ['civilian_word' => 'Cappuccino', 'undercover_word' => 'Latte', 'category' => 'Makanan & Minuman', 'difficulty' => 'hard'],

            // Tempat & Wisata (10)
            ['civilian_word' => 'Pantai', 'undercover_word' => 'Gunung', 'category' => 'Tempat & Wisata', 'difficulty' => 'easy'],
            ['civilian_word' => 'Sekolah', 'undercover_word' => 'Kampus', 'category' => 'Tempat & Wisata', 'difficulty' => 'easy'],
            ['civilian_word' => 'Pasar', 'undercover_word' => 'Mall', 'category' => 'Tempat & Wisata', 'difficulty' => 'easy'],
            ['civilian_word' => 'Bioskop', 'undercover_word' => 'Teater', 'category' => 'Tempat & Wisata', 'difficulty' => 'medium'],
            ['civilian_word' => 'Perpustakaan', 'undercover_word' => 'Toko Buku', 'category' => 'Tempat & Wisata', 'difficulty' => 'medium'],
            ['civilian_word' => 'Bandara', 'undercover_word' => 'Stasiun', 'category' => 'Tempat & Wisata', 'difficulty' => 'medium'],
            ['civilian_word' => 'Kafe', 'undercover_word' => 'Restoran', 'category' => 'Tempat & Wisata', 'difficulty' => 'medium'],
            ['civilian_word' => 'Hotel', 'undercover_word' => 'Apartemen', 'category' => 'Tempat & Wisata', 'difficulty' => 'hard'],
            ['civilian_word' => 'Museum', 'undercover_word' => 'Galeri Seni', 'category' => 'Tempat & Wisata', 'difficulty' => 'hard'],
            ['civilian_word' => 'Taman Kota', 'undercover_word' => 'Kebun Raya', 'category' => 'Tempat & Wisata', 'difficulty' => 'hard'],

            // Aktivitas & Hobi (10)
            ['civilian_word' => 'Berenang', 'undercover_word' => 'Menyelam', 'category' => 'Aktivitas & Hobi', 'difficulty' => 'easy'],
            ['civilian_word' => 'Melukis', 'undercover_word' => 'Menggambar', 'category' => 'Aktivitas & Hobi', 'difficulty' => 'easy'],
            ['civilian_word' => 'Sepak Bola', 'undercover_word' => 'Futsal', 'category' => 'Aktivitas & Hobi', 'difficulty' => 'easy'],
            ['civilian_word' => 'Lari', 'undercover_word' => 'Jalan Santai', 'category' => 'Aktivitas & Hobi', 'difficulty' => 'medium'],
            ['civilian_word' => 'Memasak', 'undercover_word' => 'Memanggang', 'category' => 'Aktivitas & Hobi', 'difficulty' => 'medium'],
            ['civilian_word' => 'Karaoke', 'undercover_word' => 'Konser', 'category' => 'Aktivitas & Hobi', 'difficulty' => 'medium'],
            ['civilian_word' => 'Berkemah', 'undercover_word' => 'Mendaki', 'category' => 'Aktivitas & Hobi', 'difficulty' => 'medium'],
            ['civilian_word' => 'Catur', 'undercover_word' => 'Dam', 'category' => 'Aktivitas & Hobi', 'difficulty' => 'hard'],
            ['civilian_word' => 'Podcast', 'undercover_word' => 'Radio', 'category' => 'Aktivitas & Hobi', 'difficulty' => 'hard'],
            ['civilian_word' => 'Yoga', 'undercover_word' => 'Pilates', 'category' => 'Aktivitas & Hobi', 'difficulty' => 'hard'],

            // Benda Sehari-hari (10)
            ['civilian_word' => 'Sepeda', 'undercover_word' => 'Motor', 'category' => 'Benda Sehari-hari', 'difficulty' => 'easy'],
            ['civilian_word' => 'Payung', 'undercover_word' => 'Jas Hujan', 'category' => 'Benda Sehari-hari', 'difficulty' => 'easy'],
            ['civilian_word' => 'Bantal', 'undercover_word' => 'Guling', 'category' => 'Benda Sehari-hari', 'difficulty' => 'easy'],
            ['civilian_word' => 'Kacamata', 'undercover_word' => 'Lensa Kontak', 'category' => 'Benda Sehari-hari', 'difficulty' => 'medium'],
            ['civilian_word' => 'Gitar', 'undercover_word' => 'Ukulele', 'category' => 'Benda Sehari-hari', 'difficulty' => 'medium'],
            ['civilian_word' => 'Laptop', 'undercover_word' => 'Tablet', 'category' => 'Benda Sehari-hari', 'difficulty' => 'medium'],
            ['civilian_word' => 'Jam Tangan', 'undercover_word' => 'Gelang', 'category' => 'Benda Sehari-hari', 'difficulty' => 'medium'],
            ['civilian_word' => 'Kompor', 'undercover_word' => 'Oven', 'category' => 'Benda Sehari-hari', 'difficulty' => 'hard'],
            ['civilian_word' => 'Pulpen', 'undercover_word' => 'Spidol', 'category' => 'Benda Sehari-hari', 'difficulty' => 'hard'],
            ['civilian_word' => 'Selimut', 'undercover_word' => 'Seprai', 'category' => 'Benda Sehari-hari', 'difficulty' => 'hard'],

            // Profesi & Peran (10)
            ['civilian_word' => 'Guru', 'undercover_word' => 'Dosen', 'category' => 'Profesi & Peran', 'difficulty' => 'easy'],
            ['civilian_word' => 'Polisi', 'undercover_word' => 'Satpam', 'category' => 'Profesi & Peran', 'difficulty' => 'easy'],
            ['civilian_word' => 'Pilot', 'undercover_word' => 'Pramugari', 'category' => 'Profesi & Peran', 'difficulty' => 'easy'],
            ['civilian_word' => 'Dokter', 'undercover_word' => 'Perawat', 'category' => 'Profesi & Peran', 'difficulty' => 'medium'],
            ['civilian_word' => 'Koki', 'undercover_word' => 'Barista', 'category' => 'Profesi & Peran', 'difficulty' => 'medium'],
            ['civilian_word' => 'Fotografer', 'undercover_word' => 'Videografer', 'category' => 'Profesi & Peran', 'difficulty' => 'medium'],
            ['civilian_word' => 'Arsitek', 'undercover_word' => 'Desainer Interior', 'category' => 'Profesi & Peran', 'difficulty' => 'medium'],
            ['civilian_word' => 'Psikolog', 'undercover_word' => 'Konselor', 'category' => 'Profesi & Peran', 'difficulty' => 'hard'],
            ['civilian_word' => 'Jurnalis', 'undercover_word' => 'Presenter', 'category' => 'Profesi & Peran', 'difficulty' => 'hard'],
            ['civilian_word' => 'Pengacara', 'undercover_word' => 'Notaris', 'category' => 'Profesi & Peran', 'difficulty' => 'hard'],

            // Alam & Hewan (10)
            ['civilian_word' => 'Kucing', 'undercover_word' => 'Anjing', 'category' => 'Alam & Hewan', 'difficulty' => 'easy'],
            ['civilian_word' => 'Matahari', 'undercover_word' => 'Bulan', 'category' => 'Alam & Hewan', 'difficulty' => 'easy'],
            ['civilian_word' => 'Hujan', 'undercover_word' => 'Salju', 'category' => 'Alam & Hewan', 'difficulty' => 'easy'],
            ['civilian_word' => 'Sungai', 'undercover_word' => 'Danau', 'category' => 'Alam & Hewan', 'difficulty' => 'easy'],
            ['civilian_word' => 'Kupu-kupu', 'undercover_word' => 'Capung', 'category' => 'Alam & Hewan', 'difficulty' => 'easy'],
            ['civilian_word' => 'Harimau', 'undercover_word' => 'Singa', 'category' => 'Alam & Hewan', 'difficulty' => 'medium'],
            ['civilian_word' => 'Mawar', 'undercover_word' => 'Melati', 'category' => 'Alam & Hewan', 'difficulty' => 'medium'],
            ['civilian_word' => 'Lumba-lumba', 'undercover_word' => 'Paus', 'category' => 'Alam & Hewan', 'difficulty' => 'hard'],
            ['civilian_word' => 'Elang', 'undercover_word' => 'Rajawali', 'category' => 'Alam & Hewan', 'difficulty' => 'hard'],
            ['civilian_word' => 'Kabut', 'undercover_word' => 'Awan', 'category' => 'Alam & Hewan', 'difficulty' => 'hard'],
        ];
    }
}
