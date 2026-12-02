# Gabay sa Attendance System

Dokumentong pantulong sa pag-aaral at pagdepensa ng system. Inilalarawan nito ang architecture, technology stack, environment, request flow, pangunahing pages, API endpoints, database, at mga syntax na ginagamit sa project.

> **Security:** Huwag ilagay sa slides, screenshots, o public repository ang aktuwal na passwords, email app passwords, o device tokens. Ang `config.php` ay maaaring may sensitibong configuration; palitan ang anumang credential na naibahagi at itago ang mga bagong value sa ligtas na configuration.

## 1. Ano ang system?

Isa itong web-based attendance at payroll system. May admin interface para mamahala ng employees, attendance, deductions, registrations, at payroll; may employee interface para makita ang attendance at payslip; at may JSON APIs para sa browser at fingerprint device.

## 2. Technology stack

| Bahagi | Gamit |
|---|---|
| PHP | Server-side logic: login, access checks, form processing, database queries, payroll calculations, at API responses. |
| MySQL | Persistent storage para sa users, employees, attendance, deductions, audit logs, at iba pang records. |
| PDO | PHP interface na ginagamit para kumonekta sa MySQL at magpatakbo ng parameterized queries. |
| HTML | Page structure at forms. |
| CSS | Page styling at responsive layout. |
| JavaScript | Browser interactions, camera/face capture, notifications, charts, at `fetch()` requests sa APIs. |
| XAMPP | Local development environment. Karaniwang Apache ang nagse-serve ng PHP at MySQL ang database server. |
| ESP32 firmware (Arduino/C++) | Kumokonekta sa Wi-Fi, fingerprint sensor, at LCD; tumatawag sa PHP APIs para sa punch, enrollment, at heartbeat. Ang sketch ay ibinahagi nang hiwalay sa project repository. |
| Fingerprint hardware | R307-compatible fingerprint sensor sa UART at 16x2 I2C LCD para magpakita ng status/result. |
| PHPMailer | SMTP email integration para sa verification at password-related email. |
| face-api.js, Tesseract.js, Chart.js | Browser-side face/camera, OCR, at chart functionality. May mga library/model na nilo-load mula sa internet. |

Hindi tinutukoy ng repository ang eksaktong PHP/MySQL version. I-verify ang versions sa aktuwal na XAMPP installation bago ilahad ang mga ito sa defense.

## 3. Project structure

- `admin/` — admin entry pages at dashboard.
- `employee/` — employee home at payslip pages.
- `api/` — JSON endpoints para sa browser at fingerprint device.
- `includes/` — shared initialization, access helpers, functions, layouts, form handlers, at dashboard sections.
- `includes/actions/` — feature-specific handlers na ginagamit ng dashboard action router.
- `includes/sections/` — mga section na ipinapakita sa admin dashboard.
- `assets/` — JavaScript, CSS, at images.
- `database/migrations/` — SQL schema migrations.
- `docs/` — project documentation.
- `storage/` — runtime status, logs, at pribadong verification data.
- `lib/` — bundled third-party libraries, kabilang ang PHPMailer.

## 4. Request at data flow

Karaniwang web page request:

```text
Browser
  -> HTTP request sa PHP page
  -> session at role checks (kung kailangan)
  -> PHP logic at PDO query sa MySQL
  -> HTML response
  -> Browser renders page; JavaScript maaaring magdagdag ng interactivity
```

Karaniwang API request:

```text
Browser o fingerprint device
  -> HTTP request sa PHP API endpoint
  -> PHP validates method, input, at access/token
  -> database operation o file operation kung kailangan
  -> JSON response at HTTP status code
```

Ang mga PHP page ay server-rendered: PHP ang bumubuo ng HTML at naglalagay ng values sa page. Ang API endpoints naman ay karaniwang nagbabalik ng JSON sa halip na buong HTML page.

### Shared initialization

- `db.php` ang gumagawa ng PDO connection sa MySQL at nagtatakda ng Manila timezone.
- `includes/bootstrap.php` ang naglo-load ng database connection at shared functions.
- `auth.php` ang nagse-set up ng session at naglalaman ng login/role/CSRF checks.
- `includes/auth_bootstrap.php` ang naglo-load ng `auth.php` at shared bootstrap.

Mga page na nangangailangan ng database pero hindi login session ay maaaring gumamit ng `bootstrap.php`; ang authenticated pages ay karaniwang gumagamit ng `auth_bootstrap.php`.

### ESP32 at fingerprint sensor

Ang Arduino sketch ang device-side counterpart ng PHP APIs:

```text
R307 fingerprint sensor
   ↕ UART (ESP32 GPIO 16/17)
ESP32 + 16x2 I2C LCD
   ↕ Wi-Fi / HTTP
PHP APIs sa XAMPP computer
   ↕ PDO
MySQL attendance database
```

Sa sketch, ginagamit ang `WiFi.h` para sa network, `HTTPClient.h` para sa HTTP requests, `ArduinoJson.h` para mag-parse ng JSON, `Wire.h` at `LiquidCrystal_I2C.h` para sa LCD, at `Adafruit_Fingerprint.h` para sa sensor. Naka-configure ang I2C pins 21/22, UART2 pins RX 16/TX 17, sensor baud rate na 57600, at LCD address na `0x27` na may 16 columns at 2 rows.

## 5. Mga pangunahing user workflows

### Login

1. Ipinapakita ng `login.php` ang login form.
2. Sa `POST`, sinusuri ng PHP ang username/email, password hash, at login-attempt limits.
3. Kinakailangan sa flow ang webcam face capture at paghahambing ng face descriptor.
4. Kapag matagumpay, inilalagay sa `$_SESSION` ang user ID, role, at employee ID.
5. Dinadala ang admin sa `admin/dashboard.php` at employee sa `employee/home.php`.

### Fingerprint clock in/out

1. Kinukuha ng sensor ang fingerprint image at hinahanap ang katugmang sensor slot. Kapag walang match, ipinapakita ng LCD ang access denied.
2. Ipinapadala ng device ang `fingerprint_id` sa `api/punch.php`.
3. Hinahanap ng PHP ang active employee na may katugmang fingerprint ID at sinusuri ang 60-second cooldown.
4. Kung walang bukas na shift, nag-iinsert ng clock-in record; kung mayroon, ina-update ito bilang clock-out.
5. Nagbabalik ang endpoint ng JSON; ipinapakita ng ESP32 ang resulta o error sa LCD at Serial Monitor.

Gumagamit ang punch flow ng database transaction at row lock upang maiwasan ang magkakasabay na scan na lumikha ng duplicate o magkasalungat na attendance operation.

### Fingerprint enrollment

1. Gumagawa ang admin side ng enrollment job para sa employee.
2. Kinukuha ng device ang queued job sa `GET /api/fingerprint_enrollment.php`.
3. Ini-enroll ng sensor ang fingerprint at ibinabalik ang resulta sa `POST` ng parehong endpoint.
4. Kapag matagumpay at valid pa ang job/employee, inuugnay ng system ang fingerprint ID sa employee.

Kailangan ng `X-Device-Token` ang enrollment at heartbeat endpoints. Ang sketch na ibinahagi para sa system ang device-side code na nagpapadala ng mga request na ito.

### ESP32 device loop at timing

Pagka-on, ini-initialize ng sketch ang Serial Monitor, LCD, fingerprint sensor, at Wi-Fi. Main loop nito:

1. Kung Wi-Fi disconnected, sinusubukang kumonekta muli; kapag walang Wi-Fi, hindi ito nagpapadala ng punch.
2. Bawat 5 segundo, muling sinusuri kung nakakonekta ang sensor.
3. Bawat 10 segundo, nagpapadala ng heartbeat kapag may Wi-Fi.
4. Bawat 1 segundo, sinusuri kung may enrollment job. Kung mayroon, ini-enroll ang daliri sa sensor at ipinapadala ang resulta.
5. Kung handa ang sensor at walang enrollment na kasalukuyang ginagawa, nagsa-scan ng fingerprint at nagpapadala ng punch kapag may match.
6. Pagkatapos ng scan, hinihintay na alisin ang daliri bago bumalik sa ready state.

Ang mga interval na ito ay mula sa kasalukuyang sketch at maaaring baguhin sa firmware.

### Deductions at admin dashboard forms

Ang dashboard forms ay ipinapadala bilang `POST` sa `admin/dashboard.php`. May hidden field na `action` ang bawat form, halimbawa `add_deduction`; ginagamit ito ng `includes/actions.php` sa `switch` para piliin ang tamang handler. Ang `action` value ay pangalan ng operation, hindi API URL.

Karaniwang handler flow:

1. Kunin ang values mula sa `$_POST`.
2. I-validate ang input at kaugnay na database records.
3. I-save ang pagbabago sa MySQL gamit ang PDO.
4. Maglagay ng audit log at flash message kung kailangan.
5. I-redirect pabalik sa kaukulang dashboard section.

### Payroll at payslip

Kinukuha ng payroll section ang attendance duration at deductions sa loob ng pay period. Kinukuwenta ng PHP ang:

```text
gross pay = oras na nagtrabaho × hourly rate
net pay   = gross pay − deductions
```

Ang payroll week sa shared helper ay nagsisimula Lunes ng 8:00 AM, Manila time. Ang employee payslip ay gumagamit ng employee ID mula sa authenticated session, hindi mula sa URL.

## 6. Pages at endpoints

Gamitin ang `{BASE_URL}` bilang app root. Sa local XAMPP, halimbawa: `http://localhost/attendance-system-v2-main`. Ang aktuwal na base URL ay maaaring mag-iba depende sa Apache/XAMPP configuration.

| Path | Method | Layunin at access |
|---|---|---|
| `/login.php` | `GET`, `POST` | Login form at authentication. |
| `/register.php` | `GET`, `POST` | Employee registration flow. |
| `/forgot.php`, `/reset.php`, `/verify.php` | Ayon sa flow (`GET`/`POST`) | Password reset at verification flows. |
| `/admin/dashboard.php` | `GET`, `POST` | Admin dashboard at dashboard form submissions; kailangan ng admin session. |
| `/employee/home.php` | `GET` | Employee attendance/pay summary; kailangan ng employee session. |
| `/employee/payslip.php` | `GET` | Payslip ng naka-login na employee; maaaring tumanggap ng `start` query parameter para sa linggo. |
| `/api/punch.php` | `POST` na may form data | Clock in/out gamit ang `fingerprint_id`; JSON response. Sa kasalukuyang file, hindi nakikita ang device-token check na mayroon sa enrollment/heartbeat APIs. |
| `/api/live_data.php` | `GET` | Live attendance data; kailangan ng admin session. |
| `/api/fingerprint_status.php` | `GET` | Fingerprint device status; kailangan ng admin session. |
| `/api/fingerprint_heartbeat.php` | `POST` | Device heartbeat/status. Kailangan ng `X-Device-Token` at `sensor_ready` na `0` o `1`. |
| `/api/fingerprint_enrollment.php` | `GET`, `POST` | Device enrollment queue at result callback. Kailangan ng `X-Device-Token`. |
| `/notifications_read.php` | `POST` | Markahang nabasa ang notification; kailangan ng login, CSRF token, at `through_id`. |

Ang lumang `admin/deductions.php`, `admin/payroll.php`, at iba pang section shortcut pages ay nagre-redirect sa katumbas na section ng dashboard. Hindi sila ang mismong feature implementation.

### Device API request/response details

| Endpoint | Request mula sa sketch | Tugon at epekto |
|---|---|---|
| `/api/punch.php` | `POST`, `Content-Type: application/x-www-form-urlencoded`, body na `fingerprint_id=<sensor-slot>`. Walang `X-Device-Token` na ipinapadala ang kasalukuyang sketch. | Sa tagumpay, JSON na may `status: "ok"` at `action: "clock_in"` o `"clock_out"`, employee `name`, at sa clock-out ay `hours` at `pay`. May HTTP error status at `message` kapag rejected, gaya ng employee not found o 60-second cooldown (`429`). |
| `/api/fingerprint_enrollment.php` (poll) | `GET` na may `X-Device-Token`; sketch polls bawat 1 segundo. | `{"status":"idle"}` kung walang job, o `{"status":"enroll","job_id":...,"fingerprint_id":...,"employee_name":"..."}`. |
| `/api/fingerprint_enrollment.php` (result) | `POST` na may `X-Device-Token`, form body na `job_id=<id>&result=success|failed`. | Ina-update ang job; kapag matagumpay ang enrollment at valid pa ang employee, inuugnay ng server ang fingerprint ID sa employee. |
| `/api/fingerprint_heartbeat.php` | `POST` na may `X-Device-Token`, form body na `sensor_ready=0` o `sensor_ready=1`; sketch nagpapadala bawat 10 segundo. | JSON na `{"status":"ok"}` kapag naisulat ang device status sa storage file. |
| `/api/fingerprint_status.php` | Admin browser `GET`, hindi ang ESP32 sketch. | Nagbabasa ng heartbeat file at nagbabalik ng `esp32_online`, `sensor_ready`, at `last_seen`. Online ang device kung hindi lalampas sa 30 segundo ang huling heartbeat. |

Nililimitahan ng sketch ang fingerprint sensor slot sa 1–127; dapat itong tumugma sa valid ID range ng hardware at enrollment job.

## 7. Database

Mga pangunahing tables na ginagamit ng application:

- `users` — login account, role, at account status.
- `employees` — employee details, status, hourly rate, at fingerprint reference.
- `attendance_logs` — clock-in at clock-out records.
- `deductions` — amount, reason, employee, at nag-apply.
- `audit_logs` — tala ng mahahalagang user/admin actions.
- `registrations` — self-registration at approval status.
- `password_resets` — password-reset token records.
- `auth_attempts` — login/signup/reset attempt tracking.
- `fingerprint_enrollment_jobs` — pila at resulta ng enrollment.
- `daily_attendance_status` — daily late/absent status.

Ang migrations sa `database/migrations/` ay nagdadagdag ng mga schema change. Dapat itugma sa kasalukuyang database ang migrations bago patakbuhin; huwag i-run nang paulit-ulit ang migration na nailapat na.

### PDO query pattern

```php
$stmt = $pdo->prepare("SELECT name FROM employees WHERE id = ?");
$stmt->execute([$employeeId]);
$employee = $stmt->fetch();
```

Ang `?` ay placeholder. Hiwalay na ipinapasa ang value sa `execute()`, sa halip na idugtong direkta sa SQL string.

## 8. Syntax quick reference

| Syntax | Paliwanag |
|---|---|
| `<?php ... ?>` | PHP block sa loob ng file. |
| `$name` | PHP variable. |
| `require_once 'file.php';` | I-load ang file; minsanan lamang. |
| `include 'file.php';` | Isama ang laman ng file, karaniwang layout o dashboard section. |
| `__DIR__` | Directory ng kasalukuyang PHP file; ginagamit sa stable na file paths. |
| `$_POST` | Data na ipinadala ng form o POST request. |
| `$_GET` | Query parameters sa URL, gaya ng `?start=...`. |
| `$_SESSION` | Data ng kasalukuyang logged-in session. |
| `$_SERVER['REQUEST_METHOD']` | HTTP method ng request, gaya ng `GET` o `POST`. |
| `if`, `elseif`, `else` | Conditional logic. |
| `foreach` | Uulitin ang code para sa bawat item sa array/list. |
| `switch`, `case` | Pumili ng handler batay sa value, halimbawa `action`. |
| `??` | Fallback value kapag key ay wala o `null`; hal. `$_POST['action'] ?? ''`. |
| `===` | Mahigpit na paghahambing ng value at uri nito. |
| `(int)`, `(float)` | Pag-convert sa integer o decimal number. |
| `<?= $value ?>` | Maikling PHP output syntax sa HTML. |
| `htmlspecialchars($value)` | I-escape ang text bago ilagay sa HTML. |
| `$pdo->prepare()` / `execute()` | Parameterized SQL query gamit ang PDO. |
| `header('Location: ...'); exit;` | I-redirect ang browser at itigil ang kasalukuyang script. |
| `json_encode($data)` | I-convert ang PHP value sa JSON API response. |
| `http_response_code(400)` | Itakda ang HTTP status code ng response. |
| `fetch()` sa JavaScript | Magpadala ng browser-side HTTP request, madalas sa API endpoint. |

## 9. Seguridad at privacy

Mga proteksyong makikita sa code:

- `requireLogin()`, `requireAdmin()`, at `requireEmployee()` para sa session at role checks.
- CSRF token sa POST forms; nililikha sa `csrfField()` at bine-verify sa `requireCsrf()`.
- PDO prepared statements para sa parameterized database queries.
- Password hash verification sa login.
- Login attempt limits at audit logging.
- Session cookie settings kabilang ang `HttpOnly`, `SameSite`, at HTTPS-aware `Secure`.
- Device token check sa fingerprint enrollment at heartbeat endpoints.

Mga limitasyon at operational notes:

- Sa kasalukuyang `api/punch.php`, hindi nakikita ang token authentication na ginagamit ng enrollment at heartbeat. Suriin ang deployment/network controls at magdagdag ng naaangkop na device authentication bago ilantad ang endpoint sa hindi pinagkakatiwalaang network.
- Gumagamit ang ibinahaging sketch ng plain HTTP at may Wi-Fi/device credentials na direktang inilagay sa source. Maaaring mabasa o makuha ang mga ito ng sinumang makakakita sa sketch o makakasagap ng hindi naka-encrypt na traffic sa network. Palitan agad ang naibahaging Wi-Fi password at device token; gumamit ng HTTPS kung suportado sa deployment, o panatilihin ang device sa pinagkakatiwalaang isolated network habang inaayos ang transport security.
- Ayon sa `docs/ID_VERIFICATION.md`, ang browser blink/head-movement check ay hindi trusted liveness service at hindi garantiya ng pagkakakilanlan.
- Ang OCR ay best-effort lamang; kailangang beripikahin ng tao ang mga detalye sa ID.
- Ang face descriptors, selfie, at ID images ay sensitibong biometric/personal data. Limitahan ang access, ingatan ang backups, at sundin ang retention at privacy requirements.
- Kailangan ng camera access ng browser permission at `localhost` o HTTPS. May mga face/OCR library at model na nilo-load mula sa public CDN/model host.
- Huwag i-commit o ipakita ang secrets mula sa `config.php`. Gumamit ng environment variables o pribadong configuration at palitan ang mga credential na nailantad.

## 10. Environment at pagtakbo locally

1. Ilagay ang project folder sa XAMPP `htdocs`.
2. Simulan ang Apache at MySQL sa XAMPP Control Panel.
3. Ihanda ang MySQL database ayon sa setup at migrations ng project.
4. I-configure ang database connection at iba pang private settings nang hindi inilalantad ang credentials.
5. Buksan ang app sa browser, halimbawa `http://localhost/attendance-system-v2-main`.
6. Para sa webcam, gumamit ng `localhost` o HTTPS at payagan ang camera access.
7. Para sa email, kailangan ng valid na SMTP settings; ang `includes/mailer.php` ay may log mode at SMTP mode.
8. I-configure ang ESP32 sketch gamit ang Wi-Fi, LAN address ng XAMPP host, API URLs, at device token. Huwag ilagay ang totoong value sa documentation o public source control.

## 11. Maikling script para sa defense

> “Ang system namin ay web-based attendance at payroll application na ginawa gamit ang PHP at MySQL. Ginagamit ng PHP ang PDO para sa database operations, habang HTML at CSS ang page interface at JavaScript ang browser-side interactions at API calls. May admin dashboard para sa employee management, attendance, deductions, registration review, at payroll; may employee pages para sa attendance at payslip. Ang ESP32 firmware na isinulat gamit ang Arduino libraries ay kumokonekta sa fingerprint sensor at LCD, at tumatawag sa PHP APIs sa XAMPP host sa pamamagitan ng Wi-Fi. Ang attendance at deduction records ay iniimbak sa MySQL at ginagamit sa pagkukuwenta ng gross at net pay. May session/role checks, CSRF protection, prepared SQL statements, at audit logging; kinikilala rin namin ang limitasyon ng face liveness check at pinoprotektahan ang biometric at ID data.”

## 12. Mga tanong na dapat handa sa Q&A

1. **Bakit PHP at MySQL?**  
   PHP ang server-side logic; MySQL ang persistent relational storage; PDO ang database interface.
2. **Paano malalaman ng server kung admin o employee ang user?**  
   Sa authenticated session at role checks gaya ng `requireAdmin()` at `requireEmployee()`.
3. **Ano ang pagkakaiba ng page at API?**  
   Ang page ay karaniwang nagbabalik ng HTML; ang API ay nagbabalik ng structured data, karaniwang JSON.
4. **Paano napipili ang dashboard form handler?**  
   Ipinapadala ng form ang hidden `action` field; binabasa ito ng `includes/actions.php` at pinipili ang `switch` case.
5. **Paano pinoprotektahan ang SQL input?**  
   Gumagamit ng PDO prepared statements at hiwalay na parameters.
6. **Ano ang kakulangan sa biometric verification?**  
   Ang face matching/liveness flow ay may false acceptance/rejection risk at hindi high-assurance identity proof.
7. **Ano ang kailangan para ma-verify ang actual deployment?**  
   XAMPP/PHP/MySQL versions, database schema/migrations, device firmware, network setup, SMTP settings, at browser permissions.
