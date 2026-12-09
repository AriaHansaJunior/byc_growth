<p align="center">
  <a href="https://laravel.com" target="_blank">
    <img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="320" alt="Laravel Logo">
  </a>
</p>

<p align="center">
  <img src="https://img.shields.io/badge/BYC%20GROWTH-Bethany%20Youth%20Community-224229?style=for-the-badge" alt="BYC GROWTH">
  <img src="https://img.shields.io/badge/Built%20with-Laravel%2010-FF2D20?style=for-the-badge&logo=laravel&logoColor=white" alt="Laravel 10">
  <img src="https://img.shields.io/badge/PHP-8.1%2B-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.1+">
  <img src="https://img.shields.io/badge/Vite-Frontend%20Build-646CFF?style=for-the-badge&logo=vite&logoColor=white" alt="Vite">
</p>

---

# 🌱 BYC GROWTH — Interactive Community & Game Center Platform

> **BYC GROWTH** (*Bethany Youth Community*) adalah platform web komunitas yang menggabungkan **profil & aktivitas persekutuan**, **direktori anggota & ucapan ulang tahun**, serta **Interactive Game Center** multi-perangkat secara *real-time*.

---

## ✨ Sorotan Utama

- **Community Hub** — Halaman utama, profil komunitas, jadwal & dokumentasi kegiatan, serta direktori anggota.
- **Birthday Wishes** — Fitur kirim dan baca ucapan ulang tahun antar anggota beserta pengingat perayaan.
- **Interactive Game Center** — Arena permainan interaktif untuk acara kebersamaan:
  - **4 game aktif** (*Guess Me!*, *BYC Growth 100*, *Werewolf*, dan *Undercover*).
  - Mendukung permainan **multi-device** lewat kode room 6 digit tanpa wajib login akun untuk peserta.
  - Dilengkapi **Bot Players** di *Werewolf* & *Undercover* untuk melengkapi jumlah pemain atau memperluas kapasitas room.
- **Admin & Master Data Portal** — Panel administrator terpisah untuk mengelola seluruh data master aplikasi (konten beranda, kegiatan, anggota, ucapan ulang tahun, kas komunitas, akun/peran, serta *hosting* sesi game).

---

## 🧩 Fitur Aplikasi

### 1. Community & Fellowship

| Modul | Deskripsi |
| :--- | :--- |
| 🏠 **Home & About** | Pengenalan komunitas **Bethany Youth Community**, visi pertumbuhan bersama, serta sorotan konten terbaru. |
| 📅 **Activities** | Daftar acara dan kegiatan komunitas lengkap dengan tanggal pelaksanaan serta deskripsi agenda. |
| 👥 **Members & Profile** | Direktori anggota komunitas, pengelolaan profil pribadi, serta penandaan anggota yang berulang tahun. |
| 🎂 **Birthday Wishes** | Pengiriman dan penerimaan surat/ucapan ulang tahun antar anggota dengan notifikasi perayaan. |

---

### 2. Interactive Game Center

> [!TIP]
> Seluruh game dirancang untuk dimainkan bersama saat *gathering* atau *fellowship* — baik melalui proyektor/layar utama maupun langsung dari HP masing-masing peserta.

#### 🔎 Game 01 — **Guess Me!**
Permainan tebak kata berbasis petunjuk visual dan slot huruf dengan sistem skor **Red Team vs Blue Team** per ronde.

#### 💯 Game 02 — **BYC Growth 100**
Kuis survei bergaya *Family Feud* di mana tim menebak jawaban populer untuk mengumpulkan hingga **100 poin** per ronde.

#### 🐺 Game 03 — **Werewolf** *(Multi-Device)*
Game deduksi sosial lengkap dengan moderator otomatis di perangkat Host dan tampilan panggung per-role di perangkat pemain:
- **Core Roles:** *Werewolf*, *Villager*, *Seer*, *Doctor*.
- **Optional Roles:** *Witch*, *Hunter*, *Cupid*, *Mayor*, *Alpha Wolf*, *Sorcerer*, *Minion*.
- **Highlight UI & Stabilitas:** Tema layar khusus saat giliran role aktif, tombol *Tap to Peek Role*, serta sinkronisasi fase *Day/Night* otomatis.
- **Bot Players:** Dapat ditambahkan oleh Host untuk mengisi slot kosong atau menambah kapasitas (*manusia selalu diprioritaskan pada role spesial*).

#### 🕵️ Game 04 — **Undercover** *(Multi-Device)*
Game deduksi kata Bahasa Indonesia yang dimainkan lintas perangkat menggunakan kode room 6 digit:
- **Base Roles:** *Civilian*, *Undercover*, dan *Mr. White* (beserta kesempatan tebakan terakhir jika tereliminasi).
- **Special Modifiers:** *Joy Fool*, *Revenger*, *Lovers* (termasuk *Cross-Faction Lovers — Last 2 Standing*), *Ghost*, dan *Mr. Meme*.
- **Multi-Game Scoring & Leaderboard:** Akumulasi poin antar game dalam satu room secara persisten.
- **Word Pair Catalog & Bot Players:** Katalog pasangan kata bawaan & kustom, serta dukungan Bot untuk melengkapi peserta.

---

### 3. Admin & Master Data Management

Tersedia portal **Admin** khusus dengan kontrol akses berbasis peran (*role-based permissions*) untuk mengatur seluruh **data master** aplikasi — meliputi konten *homepage*, data *activities*, *members*, *birthday wishes*, *cash management*, pengaturan *roles/accounts*, hingga pengelolaan katalog & *room host* pada *Game Center*.

---

## 🛠️ Tech Stack

- **Backend:** PHP 8.1+ & **Laravel 10**
- **Database:** MySQL
- **Frontend:** Blade Templates, Vanilla JavaScript (ES Modules), Custom CSS Design System, **Vite**

---

## 📄 License

Platform ini dibangun menggunakan framework Laravel. The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
