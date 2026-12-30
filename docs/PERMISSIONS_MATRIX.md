# PERMISSIONS_MATRIX — Dynamic Scope-Based RBAC Engine

> **Core Principle:** الصلاحيات ديناميكية بالكامل داخل قاعدة البيانات (ليست `if ($user->role === 'doctor')` داخل الكود). كل نقطة نهاية تتحقق من `(Permission Key + Tenant Scope + Record State)`.

---

## 1. The 12 Canonical Permission Actions

كل مورد (Resource) داخل كل Domain يُعرّف عبر صيغة `{domain}.{resource}.{action}` من قائمة الأفعال الـ 12 القياسية:

| # | Action | المعنى التشغيلي |
| :-: | :--- | :--- |
| 1 | `view` | عرض القائمة أو تفاصيل السجل ضمن النطاق المصرح به |
| 2 | `create` | إنشاء سجل جديد |
| 3 | `edit` | تعديل سجل في حالة مسموح بتعديلها (مثل `draft` أو `open`) |
| 4 | `archive` | أرشفة / Soft Delete للبيانات التعريفية فقط (ممنوع على السجلات الطبية/المالية المعتمدة) |
| 5 | `approve` | اعتماد قرار أو نتيجة أو خصم أو طلب شراء أو دخول |
| 6 | `reject` | رفض طلب أو عينة أو مطالبة أو موافقة |
| 7 | `print` | طباعة نموذج رسمي أو تقرير أو روشتة أو فاتورة (يُسجّل في `audit_logs`) |
| 8 | `export` | تصدير إلى Excel / PDF (مقيّد ومُسجّل في `phi_access_logs`) |
| 9 | `refund` | إصدار استرداد مالي أو Credit Note |
| 10 | `override` | تجاوز استثنائي موثق (تداخل دوائي حرج / تعديل تاريخ / حد خصم) — يتطلب سبباً مكتوباً |
| 11 | `sign` | التوقيع الرقمي النهائي (ملاحظة طبية، ملخص خروج، تقرير أشعة/عملية) باسم المستخدم الحالي فقط |
| 12 | `close` | إغلاق زيارة أو وردية خزينة أو فترة محاسبية أو حالة طوارئ |

---

## 2. Seven Scope Dimensions (Authorization Evaluation Tuple)

لا يكفي امتلاك المستخدم لصلاحية `emr.notes.view`؛ يقوم `PermissionEvaluator` بتقييم 7 أبعاد:
1. **`organization_id`**: إلزامي لكل دور غير `Super Admin`.
2. **`hospital_id`**: تقييد الوصول لمستشفى أو أكثر داخل المجموعة.
3. **`branch_id`**: تقييد الوصول لفرع محدد.
4. **`department_id`**: تقييد الوصول لقسم محدد (مثل الباطنة، الطوارئ، المعمل).
5. **`data_scope_level`**:
   - `organization` (كامل المجموعة)
   - `hospital` (كامل المستشفى)
   - `branch` (الفرع)
   - `department` (القسم)
   - `assigned_only` (المرضى المعيّنون للطبيب/الممرض حالياً أو في قسمه)
   - `self_only` (بوابة المريض أو ملف الموظف الشخصي فقط)
6. **`document_state`**: التحقق من حالة السجل (مثال: `edit` مسموح لـ `draft` وممنوع لـ `signed`/`posted`).
7. **`threshold_constraints`** (JSONB منظّم على الدور/المستخدم): مثل `max_discount_pct: 10`, `max_po_amount: 50000`.

---

## 3. Break-Glass Emergency Access Protocol

عند حاجة طبيب طوارئ أو عناية مركزة للوصول الفوري لملف مريض خارج قسمه لإنقاذ حياة:
1. يضغط الطبيب **"Break-Glass Emergency Access"** ويُدخل السبب الطبي الإلزامي (`clinical_justification >= 20 chars`).
2. يمنح النظام جلسة مؤقتة مقيدة بوقت (`TTL = 60 minutes`) على هذا المريض فقط في `break_glass_sessions`.
3. يُنشئ النظام فوراً سجل `AuditLog` حرج + `PhiAccessLog` + تنبيه فوري إلى **Medical Director** و**Quality/Security Officer** لمراجعة الحالة خلال 24 ساعة.

---

## 4. Default 20 Roles × Core Domains Matrix (Baseline Seed)

*(الرموز: `V` View · `C` Create · `E` Edit · `A` Archive · `Ap` Approve · `Rj` Reject · `Pr` Print · `Ex` Export · `Rf` Refund · `Ov` Override · `Sg` Sign · `Cl` Close)*

| # | Default Role | Default Data Scope | Patient & EMR | OPD / IPD / ER / OR | Nursing & MAR | LIS / RIS / PACS | Pharmacy | Billing / Ins / GL | Inventory / Proc / HR / Assets | Quality / BI / Admin |
| :-: | :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| 01 | **Super Admin** | Platform | — (No PHI by default; Audit Only) | — | — | — | — | — | Org Provisioning | Full Platform Admin + Tenants |
| 02 | **Hospital Admin** | Hospital | V (Meta), Merge Ap | V, Config | V | V, Config | V, Config | V, Config | Full Config | Admin, Roles, Audit V |
| 03 | **Hospital Manager** | Hospital / Branch | V (Summary) | V, Ap | V | V | V | V, Ap (Disc/Rf) | V, Ap (PO/HR) | BI (V/Ex), Quality (V/Ap) |
| 04 | **Medical Director** | Hospital | V, Merge Ap, Ov | V, Ap, Ov | V, Ap | V, Ap | V, Ov | — | HR Privileges (Ap) | Quality (V/Ap), BI Clinical |
| 05 | **Doctor** | Assigned / Dept (+Break-Glass) | V, C, E(draft), Sg, Pr | V, C, E, Sg, Cl | V | Order C, View Results, Critical Ack | Rx C, Ov(DDI w/ reason) | — (Zero Billing Logic) | — | Own KPIs (V) |
| 06 | **Nurse** | Assigned Ward / Dept | V, Vitals C | V, Bed Prep | V, C, E(draft), Sg(MAR/Handover) | Sample Collect, View | Return Req | — | Ward Req C | Incident C |
| 07 | **Receptionist** | Branch | V, C, E(demo), Pr(QR) | Appt/Queue V,C,E,Cl | — | — | — | Deposit / Estimate V | — | — |
| 08 | **Cashier** | Branch (Own Shift) | V (ID/MRN Only) | — | — | — | — | Inv V/C/Pr, Pay C, Shift Cl | — | Cashier Report |
| 09 | **Pharmacist** | Branch Pharmacy | V (Allergy/Meds Only) | — | — | — | Full V,C,E,Ap(Dispense),Ov(Sub),Pr | Auto Charge Event Only | Pharm Stock V,C | Expiry/Sales Rpt |
| 10 | **Lab Technician** | Branch Lab | V (ID/Order Only) | — | — | Sample V/C/Rj, Result C/E(draft), QC | — | — | Lab Reagents V | Lab Stats V |
| 11 | **Lab Supervisor** | Branch/Hosp Lab | V (ID/Order Only) | — | — | Full LIS + **Ap/Sg/Amend** Results | — | — | Lab Reagents V/Ap | Lab KPIs V/Ex |
| 12 | **Radiologist** | Branch/Hosp Rad | V (Clinical Summary) | — | — | RIS/PACS V, Report C/E/**Sg/Ap**/Pr | — | — | — | Rad KPIs V |
| 13 | **Insurance Officer** | Hospital | V (Policy/ID Only) | — | — | V (Supporting Docs) | V (Rx Docs) | Ins Full (PreAuth/Claims/Resubmit/Ex) | — | Ins Aging BI |
| 14 | **HR Manager** | Organization / Hosp | — | — | — | — | — | — | HR & Payroll Full (V,C,E,Ap,Cl,Ex) | HR Reports |
| 15 | **Accountant** | Organization / Hosp | — | — | — | — | — | Billing V/Ap/Rf + **GL Full (Post/Rev/Cl)** | Proc AP Ap, Payroll GL | Financial BI V/Ex |
| 16 | **Store Keeper** | Branch Warehouses | — | — | — | — | — | — | Inventory Full (V,C,E,Transfer,Stocktake) | Stock Reports |
| 17 | **Procurement Officer** | Organization / Hosp | — | — | — | — | — | — | Vendors, RFQ, PO, GRN (V,C,E,Pr) | Vendor Perf Rpt |
| 18 | **Quality Officer** | Hospital | V (Audit Sample, Logged) | V (Audit) | V (Audit) | V (QC) | V (Overrides) | — | Assets Calibration V | Quality/RCA/CAPA Full, BI |
| 19 | **Auditor** | Organization (Read-Only) | V (Logged) | V | V | V | V | V, Ex | V, Ex | Audit/PHI Logs V, Ex (Zero Write!) |
| 20 | **Patient** | `self_only` (+Consented Family) | Own Profile/History V, Pr | Own Appts V,C,Cancel | — | Approved Final Results V, Pr | Own Rx V, Pr | Own Statements V, Online Pay | — | Feedback C |

---

## 5. Strict Separation of Duties (SoD) Rules Enforced in Code

1. **Lab Verification SoD:** يمكن ضبط السياسة بحيث يمنع اعتماد نتيجة معمل (`lab_results.approve`) بنفس المستخدم الذي أدخلها (`entered_by_user_id`), باستثناء المشرف المصرح له صراحةً.
2. **Financial Discount & Refund SoD:** منشئ طلب الخصم أو الاسترداد (`requested_by`) لا يمكنه اعتماد طلبه نفسه (`approved_by != requested_by`).
3. **Procurement Three-Way SoD:** منشئ طلب الشراء (`PR`) لا يعتمد أمر الشراء (`PO`)، ومستلم البضاعة (`GRN`) لا يصدر دفعة المورد (`VendorPayment`).
4. **Auditor Read-Only Invariant:** دور `Auditor` ممنوع تقنياً من أي صلاحية كتابة (`create/edit/delete/approve/sign`) عبر Guard ثابت.
5. **Super Admin Zero-PHI Default:** مدير المنصة التقني لا يستطيع فتح ملفات المرضى الطبية؛ يتطلب ذلك موافقة موثقة من المستشفى (`Support Impersonation Token` مؤقت ومسجّل في `audit_logs`).
