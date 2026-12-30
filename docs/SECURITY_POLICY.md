# SECURITY_POLICY — Enterprise Healthcare Security, Privacy & Regulatory Compliance

> **Baseline Standard:** HIPAA Technical Safeguards-aligned · OWASP ASVS Level 2/3 · Egyptian Personal Data Protection Law (Law No. 151 of 2020) readiness · GAHAR accreditation auditability

---

## 1. Authentication & Session Security

1. **Password Hashing:** `Argon2id` (`memory: 65536`, `time: 4`, `threads: 2`) مع حد أدنى 12 حرفاً + منع كلمات المرور الشائعة (HIBP/local denylist).
2. **Multi-Factor Authentication (MFA):**
   - إلزامي (`Mandatory`) للأدوار الحساسة: `Super Admin`, `Hospital Admin`, `Medical Director`, `Doctor`, `Accountant`, `Pharmacist`, `Lab Supervisor`, `Auditor`.
   - يدعم `TOTP` (Google Authenticator / Authy) + رموز استرداد مشفرة أحادية الاستخدام (`mfa_recovery_codes`).
3. **Session & Token Hardening:**
   - SPA داخل المستشفى: Laravel Sanctum Cookie-based Stateful Auth مع `HttpOnly`, `Secure`, `SameSite=Lax`, CSRF Protection (`X-XSRF-TOKEN`)، ومهلة خمول قابلة للضبط لكل فرع (افتراضياً **15 دقيقة** لأجهزة التمريض/الاستقبال المشتركة، **30 دقيقة** للمكاتب).
   - Mobile / Patient Portal / External APIs: Short-lived Access Token (15 دقيقة) + Rotating Refresh Token مخزن بـ Hash في `user_sessions` مع إمكانية الإلغاء الفوري (Remote Logout / Revoke All Sessions).
4. **Brute-Force & Rate Limiting:**
   - `5` محاولات فاشلة خلال 15 دقيقة ← قفل تدريجي (`Exponential Backoff` + تنبيه أمني) مع تسجيل كل محاولة في `login_attempts`.
   - Rate Limiting منفصل لـ Login، MFA Verify، Global Search، Export، وWebhooks عبر Redis.

---

## 2. Data Protection & Encryption

| طبقة البيانات | آلية التشفير | التفاصيل |
| :--- | :--- | :--- |
| **In Transit** | `TLS 1.3` (Min TLS 1.2) | إلزامي بين المتصفح وNginx، وبين الخدمات السحابية/الهجينة، ومع PACS/HL7 عبر VPN أو mTLS. |
| **At Rest (Database)** | Full Disk / Volume Encryption (AES-256) + Application-Level Field Encryption | الحقول شديدة الحساسية (`mfa_secret`, `national_id_encrypted`, `integration_api_secrets`, `webhook_signing_secrets`) مشفرة بـ `AES-256-GCM` مع Blind Index (`HMAC-SHA256`) للبحث الدقيق على الرقم القومي دون كشفه. |
| **At Rest (Documents & DICOM)** | Private Bucket + Server-Side Encryption (`SSE-S3` / `SSE-KMS`) | **ممنوع منعاً باتاً** أي Public URL لملف مريض. التحميل عبر Authenticated Proxy أو Pre-Signed URL بصلاحية ≤ 60 ثانية. |
| **Backups** | `AES-256` Encrypted `pg_dump` / `pgBackRest` | تشفير قبل الرفع، مع فصل مفاتيح التشفير عن موقع النسخة الاحتياطية واختبار استعادة دوري شهري. |

---

## 3. Immutable Audit Trail & PHI Access Logging

1. **System Audit Log (`audit_logs`):**
   - يسجّل كل عملية: إنشاء، تعديل (Before/After diff مع تنقيح كلمات المرور والـ Tokens)، اعتماد، رفض، توقيع، طباعة، تصدير، استرداد، تجاوز (`Override`)، وتغيير صلاحيات.
   - يحمل `prev_hash` و`row_hash = SHA-256(prev_hash || payload || occurred_at)` (**Tamper-Evident Hash Chain**) للتحقق من عدم تلاعب أي شخص بالسجل حتى على مستوى قاعدة البيانات.
   - صلاحية حساب تطبيق Laravel على جدول `audit_logs` هي `INSERT` و`SELECT` فقط (**ممنوع `UPDATE` و`DELETE`** عبر PostgreSQL `REVOKE`).
2. **PHI Access Log (`phi_access_logs`):**
   - يسجّل كل عملية فتح لملف مريض، عرض نتيجة تحاليل/أشعة، تحميل مستند، أو تصدير تقرير طبي (`user_id`, `patient_id`, `resource_type`, `action`, `ip_address`, `user_agent`, `is_break_glass`, `accessed_at`).

---

## 4. File Upload & Application Security Controls

- **File Upload Validation:** التحقق من `Magic Bytes / MIME Type` الفعلي (وليس الامتداد فقط)، قائمة بيضاء صارمة (`PDF`, `JPEG`, `PNG`, `DICOM`), حد أقصى للحجم، إعادة تسمية الملف بـ UUID عشوائي، وتمريره عبر Hook فحص الفيروسات (`ClamAV` container في الإنتاج).
- **OWASP Defenses:**
  - SQL Injection: Eloquent / Parameterized Queries فقط + Static Analysis (`PHPStan`).
  - XSS: React Escaping + تطهير أي محتوى غني + `Content-Security-Policy (CSP)` صارم + `X-Content-Type-Options: nosniff` + `X-Frame-Options: DENY`.
  - IDOR: جميع الروابط تستخدم `public_id (UUIDv7)` + `Policy` تحقق من الصلاحية والنطاق + PostgreSQL RLS.
  - Secrets Management: صفر أسرار في Git؛ استخدام `.env` معزول في On-Premise أو Secret Manager (GCP/AWS/Vault) في السحابة، مع فحص `gitleaks` في CI.

---

## 5. Privacy-by-Design, Consent & Egyptian Regulatory Readiness

> **Important Compliance Notice:** هذا التصميم يجهّز الضوابط التقنية اللازمة، لكنه **لا يفترض وجود اعتماد حكومي أو تكامل وطني تلقائي**. يجب استيفاء المراجعة القانونية والتنظيمية المحلية قبل التشغيل التجاري على بيانات مرضى حقيقية.

- **Consent Management (`patient_consents`):** توثيق موافقة المريض (علاج، عملية جراحية، تخدير، نقل دم، مشاركة بيانات مع شركة التأمين، وصول العائلة عبر البوابة، والتواصل عبر SMS/WhatsApp) مع النسخة والتاريخ والتوقيع الإلكتروني أو الممسوح ضوئياً.
- **Data Retention & Legal Hold:** سياسات احتفاظ قابلة للضبط لكل مستشفى (Medical Records Retention, Financial Retention, Log Retention) مع منع الأرشفة التلقائية لأي سجل عليه `legal_hold = true`.
- **Egyptian Regulatory Alignment Checklist (Pre-Go-Live Gate):**
  - التوافق مع **قانون حماية البيانات الشخصية المصري رقم 151 لسنة 2020** (تراخيص المعالجة، حقوق صاحب البيانات، الإخطار عن خرق البيانات خلال 72 ساعة).
  - جاهزية معايير **هيئة الاعتماد والرقابة الصحية (GAHAR)** (سلامة الدواء، الإبلاغ عن النتائج الحرجة، توثيق WHO Surgical Safety Checklist، التحكم في العدوى، وحقوق المريض).
  - قابلية الربط المستقبلي (عند استيفاء الشروط الرسمية) مع **التأمين الصحي الشامل (UHI)** و**منظومة الفاتورة الإلكترونية (ETA)** عبر Adapters معزولة في `Interoperability` Module.
