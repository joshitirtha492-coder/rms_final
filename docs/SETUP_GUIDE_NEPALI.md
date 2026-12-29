# Rehabilitation Management System (RMS) — Setup ra Spec Guide

> Yo guide Roman Nepali ma lekhiyeko ho. Yo padhera jo kohi le pani project clone garera aafno computer ma chalauna sakchha.
> Last updated: 2026-12-19

---

## 1. Yo app ke ho?

RMS euta website ho jasle **dherai rehabilitation centre (rehab) haru lai ekai thau bata** chalauna dinchha.

- **Platform owner** (website banaune manchhe) le naya rehab banauchha. Rehab ko billing gardaina.
- Harek rehab ko data **chhuttai** rahanchha. Euta rehab le arko rehab ko data kahile pani dekhna sakdaina.
- Harek rehab ma **Rehab Admin** hunchha. Usle aru staff ra role (jastai Accountant, Counselor) banauchha.
- Staff le aafno role ma diyeko permission anusar matra page haru dekhchha.

Mukhya feature haru (purano XAMPP app jastai):

| Section | Ke garchha |
|---|---|
| Dashboard | Total patient, active, discharged, fee collection, expenses, chart haru, recent activity |
| Patient registration | Naya patient darta, photo, file upload, A4 print |
| Returning patient | Discharge bhayeko patient lai feri bharna (treatment #2, #3 ...) |
| Patient records | Filter (All / Active / Discharged, programme, category, referral), delete |
| Admission history | Sabai bharna ra pheri aayeko record |
| Patient accounts | Charge (monthly fee, medicine, doctor, other) ra kista payment, running balance |
| Expenses | Mahina anusar kharcha, category, CSV download |
| Staff | Staff account, photo, ID document, certificate, address |
| Roles & permissions | Custom role ra permission checkbox |
| Settings | Staff ID prefix, patient code, referral list, Gmail SMTP, logo, watermark, English/Nepali branding |
| Audit log | Kasle ke garyo bhanne record |

---

## 2. Prayog gariyeko technology ra version

> **Important:** Yo project **Node 14** ma chalne gari banaiyeko chha. Tyesaile frontend ka package haru Node 14 sanga milne version ma lock gariyeko chha. Version nabadalnu hola.

### Backend (server)

| Cheej | Version |
|---|---|
| PHP | 8.3.37 (XAMPP sanga aaune). Kamti ma 8.2 chahinchha |
| Laravel | 12.77.0 |
| Composer | 2.8.10 |
| laravel/sanctum (login session) | 4.5.0 |
| spatie/laravel-permission (role/permission) | 6.25.0 |
| pragmarx/google2fa (2FA code) | 8.0.3 |
| bacon/bacon-qr-code (2FA QR code) | 3.1.1 |
| mpdf/mpdf | 8.3.2 (aile prayog ma chhaina, pachhi PDF ko lagi) |

PHP ma yo extension haru **on** hunuparchha (`php.ini` ma `;` hataune): `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd`, `intl`, `sodium`, `zip`.

### Database

| Cheej | Version |
|---|---|
| MariaDB | 10.11.19 (XAMPP sanga aaune). MySQL 8.0 pani chalchha |
| Charset | `utf8mb4` / `utf8mb4_unicode_ci` (Nepali akshar ko lagi jaruri) |

### Frontend (browser ma dekhine bhaag)

| Package | Version |
|---|---|
| Node.js | 14.21.3 |
| npm | 6.14.18 |
| Vue | 3.5.13 |
| Vite | 4.5.5 |
| @vitejs/plugin-vue | 4.6.2 |
| PrimeVue (UI component) | 4.2.5 |
| @primevue/themes | 4.2.5 |
| PrimeIcons | 7.0.0 |
| Tailwind CSS | 3.4.17 |
| PostCSS | 8.4.49 |
| Autoprefixer | 10.4.20 |
| Pinia (state) | 2.3.0 |
| Vue Router | 4.4.5 |
| vue-i18n | 9.14.2 (install chha; translation aafno engine `src/i18n` le garchha) |
| Axios | 1.7.9 |
| Chart.js | 4.4.7 |
| vue-chartjs | 5.3.2 |

### Aru tool

| Cheej | Kina |
|---|---|
| Git 2.47 | Code clone garna |
| XAMPP | PHP ra MariaDB sajilai paauna |
| DBeaver / phpMyAdmin (optional) | Database herna |

---

## 3. Folder structure

```
arc-rehab/
├── backend/                 Laravel API (PHP)
│   ├── app/
│   │   ├── Http/Controllers/Api/   Sabai API (Patient, Account, Expense, Staff, Settings ...)
│   │   ├── Models/                 Database table ko model
│   │   ├── Services/               Business logic (numbering, upgrade, file store, mail ...)
│   │   ├── Support/Permissions.php Sabai permission ko list
│   │   └── Console/Commands/       Artisan command haru
│   ├── database/migrations/        Table banaune file haru
│   ├── resources/branding/         Attariya ARC logo (SVG)
│   ├── routes/api.php              API route haru
│   └── .env.example                Setting ko namuna
├── frontend/                Vue app
│   ├── src/views/                  Page haru (rehab/, finance/, platform/)
│   ├── src/components/             Saajha component (PhotoInput, FileManager, OtpBoxes ...)
│   ├── src/layouts/AppLayout.vue   Sidebar ra header
│   ├── src/router/index.js         Page ko URL
│   └── vite.config.js
├── docs/                    Yo guide
└── README.md
```

**Kasari kaam garchha:**
- Development ma frontend `http://127.0.0.1:5173` ma chalchha. Vite le `/api` ra `/sanctum` request lai backend `http://127.0.0.1:8000` ma pathauchha.
- Production ma `npm run build` garda frontend `backend/public/app` ma bandachha. Tyespachhi Laravel le nai sabai serve garchha (euta matra server).

---

## 4. Pahilo choti setup garne tarika (Windows)

### Step 1: Software install garnuhos

1. **XAMPP** install garnuhos (PHP 8.2+ ra MariaDB bhayeko).
2. **Node.js 14.21.3** install garnuhos. Dherai version chahiyo bhane `nvm-windows` prayog garnuhos:
   ```powershell
   nvm install 14.21.3
   nvm use 14.21.3
   ```
3. **Composer** install garnuhos (https://getcomposer.org).
4. **Git** install garnuhos.

### Step 2: PHP extension on garnuhos

`C:\xampp\php\php.ini` kholnuhos. Yo line haru ko agadi ko `;` hataunuhos:

```
extension=gd
extension=intl
extension=sodium
extension=zip
```

### Step 3: Database chalaunuhos

Hamro setup ma MariaDB **port 3307** ma, **localhost matra** ma chalchha (bahira bata access hunna).

`C:\xampp\mysql\bin\my.ini` ma `[mysqld]` bhitra:

```
port=3307
bind-address=127.0.0.1
```

XAMPP Control Panel bata **MySQL Start** garnuhos.

> Tapainko MySQL 3306 ma chha bhane, port 3306 nai rakhnu hos ra paachhi `.env` ma `DB_PORT=3306` lekhnuhos.

### Step 4: Database banaunuhos

phpMyAdmin (`http://127.0.0.1/phpmyadmin`) wa DBeaver bata yo SQL chalaunuhos:

```sql
CREATE DATABASE rms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

**Local database login:**

| Setting | Value |
|---|---|
| Host | 127.0.0.1 |
| Port | 3307 |
| Database | rms |
| Username | root |
| Password | (khali, kehi chhaina) |

> Yo `root` bina password ko setting **aafno computer ma matra** ho. Server/production ma kahile pani `root` prayog nagarnu hos. Tyaha chhuttai user banaunuhos:
> ```sql
> CREATE USER 'rms_app'@'localhost' IDENTIFIED BY 'BALIYO-PASSWORD-RAKHNUHOS';
> GRANT ALL PRIVILEGES ON rms.* TO 'rms_app'@'localhost';
> FLUSH PRIVILEGES;
> ```

**DBeaver ma connect garne:** New Connection → MariaDB → Host `127.0.0.1`, Port `3307`, Database `rms`, User `root`, Password khali → Test Connection → Finish.

### Step 5: Code clone garnuhos

```powershell
git clone <REPOSITORY-URL> arc-rehab
cd arc-rehab
```

### Step 6: Backend setup

```powershell
cd backend
composer install
copy .env.example .env
php artisan key:generate
```

`.env` file khola ra check garnuhos:

```
APP_ENV=local
APP_DEBUG=true
APP_TIMEZONE=Asia/Kathmandu
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3307
DB_DATABASE=rms
DB_USERNAME=root
DB_PASSWORD=
FRONTEND_URL=http://localhost:5173
SANCTUM_STATEFUL_DOMAINS=localhost:5173,127.0.0.1:5173,localhost:8000,127.0.0.1:8000
# Local ma 2FA code sadhai 111111 chalos bhane (production ma khali rakhne):
DEV_FIXED_OTP=111111
```

Ani table banaunuhos:

```powershell
php artisan migrate
```

> XAMPP ko PHP PATH ma chhaina bhane `php` ko satta pura path lekhnuhos, jastai `C:\xampp\php\php.exe artisan migrate`.

### Step 7: Platform owner (super admin) banaunuhos

```powershell
php artisan platform:create-admin
```

Yasle naam, email ra password sodhchha. Password kamti ma 9 akshar ko, thulo akshar, sano akshar, number ra symbol bhayeko hunuparchha. Password screen ma dekhindaina.

### Step 8: Frontend setup

Naya terminal kholnuhos:

```powershell
cd arc-rehab\frontend
npm install
```

### Step 9: App chalaunuhos (har din yahi garne)

**Terminal 1 — backend:**
```powershell
cd arc-rehab\backend
php artisan serve --host=127.0.0.1 --port=8000
```

**Terminal 2 — frontend:**
```powershell
cd arc-rehab\frontend
npm run dev
```

Browser ma kholnuhos: **http://127.0.0.1:5173**

### Step 10: Pahilo login ra rehab banaune

1. Platform owner ko email/password le login garnuhos.
2. Pahilo choti **2FA (authenticator app)** setup garna bhanchha. Google Authenticator wa Microsoft Authenticator le QR scan garnuhos. 6 ota box ma code halnuhos. (`DEV_FIXED_OTP=111111` rakheko chha bhane local ma `111111` pani chalchha.)
3. **Rehabs → Add rehab** ma gayera rehab banaunuhos. Rehab ko code (jastai `ATR`) staff ra patient ID ma basne bhayekole unique hunuparchha.
4. Rehab Admin ko email ra temporary password rakhnuhos. Rehab Admin le pahilo login ma password badlinchha ra 2FA setup garchha.

### Logo rakhne

Rehab Admin le **Settings → Branding** bata PNG/JPG/WEBP logo upload garna sakchha.
Attariya ko ARC logo (SVG) server bata yasari rakhne:

```powershell
php artisan rehab:set-logo ATR resources/branding/attariya-arc-logo.svg
```

---

## 5. Database ko design

### Euta database, harek rehab chhuttai

- Sabai rehab ko data **euta database `rms`** ma baschha.
- Rehab sanga sambandhit harek table ma **`rehab_id`** column chha.
- Laravel ko global scope (`App\Models\Concerns\BelongsToRehab`) le harek query ma aafai `WHERE rehab_id = (login gareko manchhe ko rehab)` thapchha. Tyesaile euta rehab le arko ko data dekhna sakdaina.
- **Email** puraa platform ma unique hunchha. Login garda email le nai kun rehab ho bhanera thaha hunchha.
- File haru (photo, document, logo) `backend/storage/app/private/rehabs/{rehab_id}/...` ma basne gari surakshit rakhinchha. Yo public folder hoina; login gareko ra permission bhayeko manchhe le matra API bata herna paauchha.

> **Pura database ko exact structure** (harek table, column, type, index, foreign key ra SQL script) [`docs/DATABASE.md`](DATABASE.md) ma chha. Tyo file live database bata banaeko ho ra tyasko SQL le ekdam uhi database banchha bhanera jaanch gariyeko chha.

### Table haru ra tinko kaam

**Platform ra login**

| Table | Kaam |
|---|---|
| `rehabs` | Rehab haru (naam, Nepali naam, code, logo, status active/suspended) ra software **subscription**: `subscription_plan`, `subscription_fee`, `subscription_starts_at`, `subscription_due_at` (arko payment), `subscription_expires_at`, `subscription_notes`, ra band garda `suspension_type` (payment = hold, other = suspend), `suspended_at` |
| `users` | Sabai account: platform owner (`is_platform_admin=1`, `rehab_id` khali) ra staff (`rehab_id` bhayeko). Staff ID, phone, designation, address, photo, 2FA, lockout |
| `password_reset_tokens` | Password bhuleko bela ko token |
| `sessions` | Login session (encrypted) |
| `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` | Role ra permission (spatie). `roles.rehab_id` le role lai rehab anusar chhuttyauchha |
| `audit_logs` | Kasle, kahile, ke garyo (rehab bhitra ra platform) |
| `email_logs` | Pathayeko email ko record (sent / failed / skipped) |

**Rehab ko setting**

| Table | Kaam |
|---|---|
| `rehab_settings` | Key/value setting: staff ID prefix, patient code start, referral list, SMTP, branding, watermark. SMTP password encrypted rahanchha |
| `sequences` | Staff ID ra patient code ko number, race-safe tarika le |
| `address_toles` | Nepal address ko tole/gaun ko list |

**Patient**

| Table | Kaam |
|---|---|
| `patients` | Patient ko bibaran: code, naam, phone, DOB (BS ra AD), age, gender, blood group, citizenship, address, responsible person, referral, medical/substance history, status, photo |
| `admissions` | Harek treatment: treatment number, admission date, programme (4 month, 6 month, 1 year, custom), expected discharge, discharge date/type/reason, category (in-house, out-house, volunteer staff), monthly fee, assigned staff |
| `patient_category_changes` | Category upgrade ko history (manual wa automatic) |
| `documents` | Patient ra staff ka file: admission form, medical report, medical history, gallery, identity, certificate |

**Paisa**

| Table | Kaam |
|---|---|
| `account_charges` | Patient lai lagaeko charge: monthly fee (mahina sahit; euta mahina ma ekpatak matra), medical & medicine, doctor, other |
| `account_payments` | Patient le tirekko kista: amount, method (Cash, Bank Transfer, Digital Wallet, Cheque, Other), reference, notes |
| `expense_categories` | Kharcha ko category (Vegetables, Rice, Grocery, Other + custom) |
| `expenses` | Kharcha (category, description, amount, date-time). Chalirakheko mahina ma matra thapna milchha |
| `support_tickets` | Help center ko ticket: TKT-00001 jasto number, subject, category, priority, status (open, in progress, waiting, resolved, closed) |
| `support_messages` | Ticket bhitra ko kura-kani (rehab le lekheko wa support team le lekheko) |
| `support_attachments` | Ticket ma rakheko screenshot / PDF (rehab ko private folder ma) |
| `support_reads` | Kasle kun ticket kahile kholyo; yesaile "naya jawaf" badge (rato number) dekhaunchha |

**Laravel ko aafno**

| Table | Kaam |
|---|---|
| `migrations` | Kun migration chalisakyo |
| `cache`, `cache_locks` | Cache |
| `jobs`, `job_batches`, `failed_jobs` | Background kaam |

### Number kasari banchha

| Cheej | Format | Udaharan |
|---|---|---|
| Staff ID | `{rehab code}-{prefix}-{4 digit}` | `ATR-ST-0001` |
| Patient code | `{rehab code}-{6 digit}` | `ATR-100001` |

Prefix ra suru number **Settings** bata badalna milchha. Number kahile pani dohoridaina.

### Paisa ko niyam (purano XAMPP jastai)

- Charge ra payment **permanent** hunchha. Edit/delete hudaina.
- Payment le baki rakam (balance) bhanda badhi hune gari tirna mildaina.
- Euta patient ko euta mahina ko monthly fee ekpatak matra lagchha.
- Charge wa payment bhayeko patient lai delete garna mildaina. Discharge garne.

### Category upgrade ko niyam

- In-house → Out-house → Volunteer staff. Agadi matra jana milchha, pachhi farkina mildaina.
- In-house patient ko programme sakiye pachhi aafai Out-house ma janchha. Yo patient page kholda ra harek din 00:15 ma chalchha.

Harek din chalaunko lagi server ma Laravel scheduler chalaunuhos:

```powershell
php artisan schedule:work
```

(Linux server ma cron: `* * * * * php /path/backend/artisan schedule:run`)

Hatale chalaune: `php artisan patients:process-upgrades`

---

## 5.1 Patient discharge form

Patient page ma **Discharge** thichda pura form khulchha:
- Discharge miti, prakar (programme completed, self discharge, referred, absconded, other), discharge hunda ko awastha (Improved / Stable / No change / Worse), karan.
- Upachar ko saransh ra pragati, chalairakhne aushadhi, salah ra sifaris, follow-up bhet ko miti.
- Kasle lagyo (naam, naata, phone) — responsible person bata aafai bharinchha.

Confirm garepachhi sidhai **Discharge Summary** (A4) khulchha: **Print A4** wa **Download PDF** (print window ma "Save as PDF" chhannuhos; file ko naam aafai `Discharge-ATR-100006-T1` jasto hunchha).
Pachhi pani patient page ko treatment history ma **Discharge form** (herna/print) ra **Edit** (sachyauna) chha. Sachyaeko kura audit log ma basnchha.
Database: `admissions` table ma `discharge_condition`, `discharge_summary`, `discharge_medications`, `discharge_advice`, `follow_up_date`, `handed_over_to`, `handed_over_relationship`, `handed_over_phone`.

## 6. Role ra permission

Default ma **Rehab Admin** role matra hunchha (sabai permission). Aru role Rehab Admin le banauchha.

| Permission | Kaam |
|---|---|
| `patients.view` | Patient record, profile, file, admission history herna |
| `patients.manage` | Darta, edit, file upload, returning treatment, upgrade, discharge |
| `patients.delete` | Patient permanent delete (ledger nabhayeko matra) |
| `accounts.view` | Patient account, charge, payment, balance herna |
| `accounts.manage` | Charge ra payment record garna |
| `expenses.view` | Kharcha herna |
| `expenses.manage` | Kharcha ra category thapna |
| `staff.manage` | Staff account banauna/edit garna |
| `roles.manage` | Role ra permission milauna |
| `settings.manage` | Setting, branding, email |
| `audit.view` | Audit log herna |

Dashboard sabai le dekhchha, tara permission nabhayeko bhaag "Restricted" dekhinchha wa lukinchha.

---

## 6.1 Platform owner (admin dashboard)

Platform owner le yo dekhchha:

| Page | Ke dekhinchha |
|---|---|
| Overview | Rehab sankhya, **active subscription**, active staff, sabai patient. Card ma click garda list khulchha. Tala sabai rehab ko subscription table (start, payment due, expiry, kati din baki, status) |
| Rehabs | Rehab list, subscription status sahit. Rehab kholda: subscription edit/renew, contact, admin, ra tyo rehab ko staff ra patient list |
| Staff | Sabai rehab ko staff, **rehab anusar chhuttai group** ma. Naam ma click garda detail |
| Patients | Sabai rehab ko patient, **rehab anusar group** ma. Naam ma click garda record |
| Activity log | Platform owner le gareko sabai kaam |

**Subscription status aafai nikalinchha:**

| Status | Kahile |
|---|---|
| On hold (unpaid) | Payment nabhayeko le rehab lai **temporary hold** gariyeko chha |
| Suspended | Arko karan le rehab suspend gariyeko chha |
| Expired | Expiry ko samaya bitisakyo |
| Payment due | "Next payment due" ko samaya bitisakyo |
| Expiring soon | Expiry 15 din bhitra chha |
| Active | Mathiko kunai pani hoina |
| Not set | Subscription rakheko chhaina |

**Payment nabhaye temporary hold (Hold / suspend):**

1. Rehab page ma **Hold / suspend** thichnuhos → **Hold until the subscription is paid** chhannuhos → **Put on hold**.
2. Tyo rehab ka sabai staff turuntai logout hunchhan. Login garda yo sandesh aauchha: "subscription paid nabhayesamma access hold chha, data surakshit chha". (Galat password halne lai yo sandesh dekhaudaina.)
3. Kunai data metindaina.
4. Payment aayepachhi: **Edit / renew** ma naya miti halnuhos ra **"Payment received — resume access"** tick garnuhos (default ma tick hunchha) → Save. Rehab aafai **Active** hunchha.
   Wa sidhai **Resume access** button thichnuhos.

Arko karan le band garnu paryo bhane **Suspend for another reason** chhannuhos (karan anivarya).
Harek hold, suspend ra resume Activity log ma lekhinchha.

> Expire bhaye pani rehab aafai band hudaina; tapaile **Put on hold** garnu parchha.

**Patient ko privacy:** Platform owner le patient ko parichaya (naam, code, umer, phone, address, responsible person) ra bharna/discharge ko jankari matra dekhchha. **Medical history, substance history, care notes, file/photo ra paisa ko hisab** platform owner lai pathaudaina; tyo rehab bhitra matra rahanchha. Harek patient record kholda Activity log ma lekhinchha.

---

## 6.2 Help center (support ticket)

Rehab ka staff lai samasya pare **Help & support** menu (wa mathi ko **?** / 🔔 button) bata ticket kholna milchha:

1. **New ticket** → subject, ke bare ma (kei chalena, login, galat data, subscription, naya feature, arko), kati jaruri (Low/Normal/High/Urgent), samasya lekhne, chahe 3 ota samma screenshot / PDF (5 MB samma).
2. Ticket number (jastai `TKT-00004`) aauchha ra platform owner lai **turuntai thaha hunchha**: menu ma rato number, 🔔 ma badge, app khulai rakheko bhaye popup, ra email (server ko `.env` MAIL settings bata).
3. Platform owner **Support inbox** ma sabai rehab ko ticket dekhchha (Urgent pahile), kholera jawaf dinchha, screenshot rakhna milchha, ra status chhannchha: Open, In progress, Waiting for rehab reply, Resolved, Closed. Priority pani badlina milchha.
4. Jawaf aayepachhi ticket kholne staff ko menu ma rato number aauchha (1 minute bhitra), ra rehab ko Gmail setting bhaye email pani jaanchha.
5. Staff le feri reply garna milchha (Resolved bhayeko ticket ma reply garda feri Open hunchha). Samasya sakiye **Close ticket**.

**Kasle ke dekhchha:**
- Samanya staff: aafule kholeko ticket matra.
- Rehab Admin: aafno rehab ka sabai ticket.
- Arko rehab le kahile pani dekhdaina. Platform owner le sabai.
- Email ma ticket number ra subject matra jaanchha (bhitra ko kura hoina), kinaki tyasma patient ko kura huna sakchha.
- Harek ticket, reply ra status change Activity log / Audit log ma lekhinchha.

> Note: Hold ma rakheko rehab ka staff login garna sakdainan, tesaile tinle ticket kholna sakdainan. Tinle phone/email bata samparka garnu parchha.

## 7. Security

- Login session cookie le hunchha (Sanctum), CSRF protection sahit.
- Admin ko lagi **2FA** anivarya. Code 6 ota chhuttai box ma halne. Phone haraye **recovery code** chalchha.
- Dherai choti galat password halyo bhane account kehi samaya lock hunchha.
- Password policy: 9+ akshar, thulo, sano, number, symbol.
- Naya staff le pahilo login ma password badlinuparchha.
- Harek mahatwapurna kaam `audit_logs` ma basnchha.
- File upload ma file ko bhitri content check garinchha (naam matra hoina). File private folder ma random naam le basnchha.
- `DEV_FIXED_OTP` (111111) **`APP_ENV=local` ma matra** chalchha. Production ma aafai band hunchha.

### 7.1 Website lai tutna nadine suraksha

| Kura | K garchha |
|---|---|
| **Rate limit (sabai API)** | Euta user le 1 minute ma 300 bhanda badi request pathauna paudaina (login nagareko bhaye IP anusar). `.env` ma `API_RATE_PER_MINUTE` le milauna milchha. Dherai bhaye "Too many requests" aauchha, website tutdaina. |
| **Rate limit (kaam anusar)** | Login 20/min, 2FA 20/min, password reset 10/min, upload 30/min, ticket 10/min, paisa entry 60/min. |
| **Account lock** | 5 choti galat password = 15 minute lock. |
| **Idempotency (dohoryaera save nahune)** | Patient register, charge, payment, kharcha, ticket ra ticket reply ma ek-ek "key" jaanchha. Double click garda wa internet slow bhayera feri pathauda **euta matra** record bannchha. Ekai samaya ma 2 request aaye pani duplicate bandaina (database ko unique niyam). |
| **Galat akshar** | Bigreko (UTF-8 nabhayeko) text aaye "retype garnuhos" bhanchha, server error hudaina. |
| **Login nagareko request** | Jahile pani "Please sign in" (401) aauchha, error 500 hudaina. |
| **Load balancer** | App le session ra cache database ma rakhchha, tesaile dherai server ma ek saath chalauna milchha. Load balancer pachhadi rakhda `.env` ma `TRUSTED_PROXIES=` ma balancer ko IP halnuhos, natra sabai user eutai IP jasto dekhinchhan ra rate limit / lock milena. |
| **File (dherai server bhaye)** | Upload file haru `storage/app/private` ma basnchhan. Dherai server bhaye yo folder sabai server le share garne disk (NFS) ma rakhnuhos, wa S3 jasto storage ma saarnuhos. Euta server bhaye kehi garnu pardaina. |
| **Production** | `APP_ENV=production`, `APP_DEBUG=false` anivarya. Test account (DevSeeder) production ma kahile pani nachalaunuhos. |

---

## 8. Email (Gmail SMTP)

Purano XAMPP app ma email setup gariyeko thiyena (off thiyo). Yaha harek rehab ko aafnai Gmail hunchha:

1. Gmail account ma **2-Step Verification** on garnuhos.
2. Google Account → Security → **App passwords** ma gayera 16 akshar ko app password banaunuhos.
3. App ma **Settings → Email** ma: Host `smtp.gmail.com`, Port `587`, Security `TLS`, Gmail account, App password, From email, From name halnuhos. Ani **enabled** on garnuhos.
4. Naya patient darta hunda active staff lai email janchha. Kunai staff le **My account** bata band garna sakchha.

Platform owner ko password reset email backend `.env` ko `MAIL_*` setting bata janchha (local ma `MAIL_MAILER=log`, email file ma matra lekhinchha: `backend/storage/logs/laravel.log`).

---

## 8.1 English / Nepali (EN | ने)

- Harek page ko mathi daya kuna ma **EN | ने** switch chha. Login page ma pani chha.
- Chhaneko bhasa yo computer/browser ma yaad rahanchha (`localStorage` ko `rms.lang`).
- Kunai page ma chhuttai code lekhnu pardaina. `frontend/src/i18n/index.js` le screen ma dekhiyeko English shabda lai aafai Nepali ma badalchha.
- Naya shabda thapnu paryo bhane `frontend/src/i18n/ne.js` ma `'English text': 'नेपाली'` thapne. Number wa naam bhayeko vakya ko lagi `frontend/src/i18n/patterns.js`.
- Manchhe le lekheko kura (naam, note, email) translate hudaina. Kunai thau translate garnu chhaina bhane tyo element ma `translate="no"` rakhne.
- Kunai pani data Google wa bahira pathaudaina.

---

## 9. Production build (euta server ma)

```powershell
cd frontend
npm run build          # backend/public/app ma bandachha
cd ..\backend
php artisan migrate --force
php artisan config:cache
php artisan route:cache
```

Production `.env` ma:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://tapainko-domain
FRONTEND_URL=https://tapainko-domain
SESSION_SECURE_COOKIE=true
SANCTUM_STATEFUL_DOMAINS=tapainko-domain
DEV_FIXED_OTP=
```

Ani DB ko lagi `root` hoina, chhuttai user. Test account kahile pani production ma narakhnu hos.

---

## 10. Kaam lagne command haru

| Command | Kaam |
|---|---|
| `php artisan serve --host=127.0.0.1 --port=8000` | Backend chalaune |
| `npm run dev` | Frontend chalaune (frontend folder bhitra) |
| `npm run build` | Production frontend banaune |
| `php artisan migrate` | Table banaune / update garne |
| `php artisan migrate:fresh` | **Sabai data metayera** table feri banaune (local ma matra!) |
| `php artisan platform:create-admin` | Platform owner banaune |
| `php artisan rehab:set-logo ATR path/logo.svg` | Rehab ko logo rakhne |
| `php artisan patients:process-upgrades` | Programme sakeko in-house patient lai out-house banaune |
| `php artisan schedule:work` | Dainik kaam (upgrade) aafai chalaune |
| `php artisan route:list --path=api` | Sabai API route herne |
| `php artisan migrate` (naya version ma) | Naya column (jastai subscription) thapne. Purano data metaudaina |

---

## 11. Samasya ra samadhan

| Samasya | Samadhan |
|---|---|
| `could not find driver` | `php.ini` ma `extension=pdo_mysql` on garnuhos |
| `SQLSTATE[HY000] [2002]` connection refused | MySQL chaliraheko chha? Port 3307 ho ki 3306? `.env` ko `DB_PORT` check garnuhos |
| Nepali akshar `????` dekhinchha | Database `utf8mb4` ma banaunuhos |
| Login garda `419` wa `401` | `SANCTUM_STATEFUL_DOMAINS` ma browser ko address (port sahit) chha ki chhaina check garnuhos. `127.0.0.1` ra `localhost` chhuttai ho |
| `npm install` ma error | `node -v` le 14.21.3 dekhauchha ki check garnuhos |
| Page khali/seto | Browser refresh garnuhos. Pahilo choti Vite le page compile garna samaya linchha |
| PHP `php` command bhetiyena | `C:\xampp\php\php.exe` pura path prayog garnuhos |
| Photo upload bhayena | `php.ini` ma `upload_max_filesize=10M` ra `post_max_size=50M` rakhnuhos |
