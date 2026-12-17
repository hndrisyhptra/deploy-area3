# Setup Firebase untuk Push Notification IMPACT

Panduan ini untuk pengelola IMPACT yang menyiapkan Firebase Cloud Messaging (FCM) agar push notification tugas, reminder SLA, dan eskalasi L1–L4 bisa terkirim ke HP dan desktop. Nama menu di Firebase/Google Cloud Console bisa sedikit berubah; ikuti nama yang paling mirip.

Biaya: FCM gratis di paket **Spark**. Tidak perlu mengaktifkan billing.

## A. Buat project Firebase

1. Buka [console.firebase.google.com](https://console.firebase.google.com) dengan akun Google kantor. Sebaiknya akun bersama tim, bukan akun pribadi, agar akses tidak hilang saat orang berganti.
2. **Add project** (Tambahkan project) → nama `impact-tif3` → Google Analytics **dimatikan** (tidak dipakai) → **Create project**.

## B. Daftarkan aplikasi web

3. Di **Project Overview**, klik ikon **Web** (`</>`).
4. App nickname: `IMPACT PWA`. **Jangan** centang Firebase Hosting. Klik **Register app**.
5. Salin nilai dari `firebaseConfig` yang muncul. Yang dipakai IMPACT:
   - `apiKey`
   - `projectId`
   - `messagingSenderId`
   - `appId`

   Nilai ini publik (ikut tampil di browser), tetapi tetap dibatasi di langkah E.

## C. Aktifkan Cloud Messaging dan buat kunci Web Push

6. Klik ⚙ **Project settings** → tab **Cloud Messaging**.
7. Pastikan **Firebase Cloud Messaging API (V1)** berstatus **Enabled**. Jika **Disabled**: klik ⋮ → **Manage API in Google Cloud Console** → **Enable**. API "Legacy" biarkan nonaktif.
8. Di bagian **Web configuration** → **Web Push certificates** → **Generate key pair**. Salin **Key pair** (kunci publik VAPID).

## D. Buat kredensial server (service account)

Kredensial ini **rahasia**. Jangan dikirim lewat chat, WhatsApp, atau email, dan jangan di-commit ke Git.

9. Di Firebase Console project `impact-tif3`: ⚙ **Project settings** → tab **Service accounts**.
10. Pastikan **Firebase Admin SDK** terpilih, lalu klik **Generate new private key** → **Generate key**. Browser langsung mengunduh satu file `.json` (cek folder **Downloads**; nama file berawalan `impact-tif3-firebase-adminsdk-…`).
11. Pastikan isi file memuat `"project_id": "impact-tif3"` dan `client_email` berakhiran `@impact-tif3.iam.gserviceaccount.com`. Service account dari project lain (mis. `…@qosmic-505107.iam.gserviceaccount.com`) tidak berhak mengirim untuk project `impact-tif3`.

> Alternatif dengan hak minimum: [console.cloud.google.com](https://console.cloud.google.com) → **pilih project `impact-tif3` di bilah atas** → **IAM & Admin** → **Service Accounts** → **Create service account** `impact-fcm-sender` → role **Firebase Cloud Messaging API Admin** (dicari di kotak *Select a role*, bukan di daftar API) → buka akun tersebut → tab **Keys** → **Add key** → **Create new key** → **JSON**. Bila muncul pesan *key creation is disabled* (kebijakan organisasi), pakai langkah 9–10.

## E. Batasi API key web

12. Google Cloud Console → **APIs & Services** → **Credentials** → buka API key **Browser key (auto created by Firebase)**.
13. **Application restrictions**: **Websites** → tambah `https://impact.solusee.id/*`.
14. **API restrictions**: **Restrict key** → centang **Firebase Installations API** dan **FCM Registration API** → **Save**. Perubahan berlaku dalam beberapa menit.

    **FCM Registration API** adalah API, bukan role IAM. Bila tidak muncul di daftar, aktifkan dulu: **APIs & Services** → **Library** → cari `FCM Registration API` → **Enable**, lalu ulangi langkah 14. Bila masih ragu, lewati langkah 14 dulu (cukup batasi website di langkah 13) dan lanjutkan setelah uji kirim berhasil.

## F. Pasang di server

15. Salin file JSON ke server dengan akses terbatas. Pilih salah satu:

    - **Lewat VS Code Remote** (paling mudah): buka terminal VS Code yang tersambung ke server, jalankan `mkdir -p ~/secrets && chmod 700 ~/secrets && code ~/secrets/impact-fcm.json`. Buka file JSON hasil unduhan di laptop dengan Notepad/TextEdit, salin seluruh isinya, tempel ke tab VS Code tadi, lalu **Save**. Jalankan `chmod 600 ~/secrets/impact-fcm.json`.
    - **Lewat scp**:

      ```bash
      scp impact-fcm.json telkom@10.110.13.17:/home/telkom/secrets/impact-fcm.json
      ssh telkom@10.110.13.17 'chmod 600 /home/telkom/secrets/impact-fcm.json'
      ```

    Setelah file ada di server, hapus salinan di folder Downloads laptop.

16. Ubah menjadi base64 (satu baris) untuk `.env`:

    ```bash
    base64 -w0 /home/telkom/secrets/impact-fcm.json
    ```

17. Tambahkan ke `/home/telkom/Dompis-Cons/.env`. Backup `.env` terlebih dahulu.

    Tulis dengan format `KEY=nilai`, satu per baris, tanpa koma. Jangan menempel blok `firebaseConfig` apa adanya (`apiKey="…",`): Docker Compose akan gagal membaca `.env` dan deploy berikutnya berhenti.

    ```dotenv
    PUSH_ENABLED=false
    FIREBASE_PROJECT_ID=impact-tif3
    FIREBASE_API_KEY=...
    FIREBASE_MESSAGING_SENDER_ID=...
    FIREBASE_APP_ID=...
    FIREBASE_VAPID_PUBLIC_KEY=...
    FIREBASE_CREDENTIALS_BASE64=...
    ```

18. Muat ulang container agar `.env` terbaca:

    ```bash
    cd /home/telkom/Dompis-Cons && docker compose up -d app queue scheduler
    ```

Selama `PUSH_ENABLED=false`, tombol **Aktifkan notifikasi** sudah tampil dan perangkat bisa didaftarkan, tetapi pesan hanya dicatat di **Log Push** (status *Dry-run*).

## G. Uji coba

19. Di HP Mitra: buka IMPACT → **Profil** → **Notifikasi** → **Aktifkan** → izinkan.
    - iPhone: install IMPACT ke Layar Utama dulu (iOS 16.4 ke atas), buka dari ikon, baru aktifkan.
    - Android: pakai Google Chrome.
20. Ubah `.env` menjadi `PUSH_ENABLED=true`, lalu ulangi langkah 18.
21. Kirim pesan uji:
    - Dari web: menu **Log Push Notifikasi** → **Kirim uji ke perangkat saya**, atau tombol **Kirim uji** di Profil.
    - Dari server: `docker exec dompis-app php artisan push:test <username>`
22. Pantau di **Log Push Notifikasi**: status *Terkirim*, *Gagal*, atau *Tanpa perangkat*, beserta detail per perangkat.

## H. Operasional

- **Reminder SLA** berjalan otomatis setiap hari pukul 07:00 WIB (`PUSH_SLA_RUN_AT`). Simulasi tanpa mengirim: `php artisan push:sla-reminders --dry-run --date=2027-01-10 -v`.
- **Angka anggaran hari, level, dan penerima** diatur di `config/push.php`.
- **Rotasi kunci**: buat key JSON baru, ganti `FIREBASE_CREDENTIALS_BASE64`, muat ulang container, lalu hapus key lama di Cloud Console.
- **Jaringan**: tidak perlu membuka port masuk. Server hanya butuh akses keluar ke `oauth2.googleapis.com` dan `fcm.googleapis.com`.
- **Mematikan darurat**: set `PUSH_ENABLED=false` lalu muat ulang container. Pesan tetap tercatat di log.
