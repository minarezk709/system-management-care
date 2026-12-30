# UI_DESIGN_SYSTEM — Enterprise Healthcare UX & RTL/LTR System

> **Stack:** React 19 + TypeScript (Strict) + Tailwind CSS + Headless Accessible Primitives (Radix UI) + TanStack Query + TanStack Table + React Hook Form + Zod  
> **Visual Ethos:** **Swiss Clinical Precision** — وضوح طبي فائق، كثافة معلومات متوازنة بدون ازدحام، تباين WCAG AA/AAA، وصفر مؤثرات بصرية مشتّتة.

---

## 1. Design Tokens (Light & Dark Modes)

| Token Role | Light Mode | Dark Mode | Clinical Usage |
| :--- | :--- | :--- | :--- |
| `--bg-canvas` | `#F6F8FA` | `#0B1220` | خلفية مساحة العمل الرئيسية |
| `--bg-surface` | `#FFFFFF` | `#111B2E` | البطاقات، الجداول، الدرج الجانبي |
| `--bg-subtle` | `#EEF2F6` | `#18243A` | الصفوف المميزة وحالات Hover |
| `--border-default` | `#D8E0EA` | `#24344F` | حدود الجداول والحقول |
| `--text-primary` | `#0F172A` | `#F1F5F9` | النصوص الأساسية والأسماء الطبية |
| `--text-secondary` | `#475569` | `#94A3B8` | التسميات والمعلومات الثانوية |
| `--brand-primary` | `#0F766E` (Clinical Teal) | `#14B8A6` | الإجراء الرئيسي وحالة العنصر النشط |
| `--clinical-critical` | `#DC2626` | `#F87171` | ESI-1، قيم Panic، حساسية دوائية خطيرة، Hard-Stop |
| `--clinical-high` | `#D97706` | `#FBBF24` | ESI-2، تحذيرات تداخل دوائي، سرير Dirty |
| `--clinical-normal` | `#15803D` | `#4ADE80` | سرير Available، نتيجة طبيعية، فاتورة مسددة |
| `--clinical-info` | `#0369A1` | `#38BDF8` | محجوز، قيد الفحص، معلومات |

### Typography & Bidirectional (RTL/LTR) Safety Rules
- **Arabic Font:** `IBM Plex Sans Arabic` / `Cairo` · **Latin & Clinical Codes:** `Inter` · **Tabular Numbers (`MRN`, Vitals, Doses, Money, Timestamps):** `IBM Plex Mono` مع `font-variant-numeric: tabular-nums`.
- **CSS Logical Properties ONLY:** يُمنع استخدام `ml-*`, `mr-*`, `pl-*`, `pr-*`, `left-*`, `right-*`, `text-left`, `text-right` داخل Tailwind؛ يُلزم استخدام `ms-*`, `me-*`, `ps-*`, `pe-*`, `start-*`, `end-*`, `text-start`, `text-end`.
- **BiDi Isolation:** كل كود طبي، رقم MRN، رقم فاتورة، جرعة، أو اسم دواء إنجليزي داخل جملة عربية يُغلّف بـ `<bdi dir="ltr">` لمنع تشوه الاتجاه.

---

## 2. Reusable Enterprise Component Library (`frontend/src/shared/components/`)

1. **`EnterpriseShell`:** قائمة جانبية ديناميكية مبنية حصراً من صلاحيات المستخدم (`usePermission`) + شريط علوي يحوي: محوّل المستشفى/الفرع، البحث العالمي (`Ctrl+K` / `Cmd+K` بالـ MRN/الاسم/الفاتورة)، مركز الإشعارات، محوّل اللغة `AR/EN`، ومحوّل `Light/Dark`.
2. **`ClinicalDataTable` (TanStack Table):** Server-side Pagination، فرز متعدد، فلاتر متقدمة قابلة للحفظ، إظهار/إخفاء الأعمدة (`Column Visibility`)، وتصدير `Excel/PDF` محكوم بالصلاحيات.
3. **`PatientIdentityBanner` (Sticky Header):** شريط علوي ثابت في كل شاشة طبية يعرض صورة المريض + الاسم + `MRN` + العمر/الجنس + **شارات الحساسية الحمراء** + فصيلة الدم + حالة التأمين (لمنع خطأ الخلط بين مريضين — Wrong-Patient Error).
4. **`HardStopSafetyModal`:** نافذة إلزامية غير قابلة للإغلاق بالنقر خارجها؛ تُستخدم فقط لحالات: نتائج المعمل الحرجة (`Panic Readback`)، تداخلات الدواء الخطيرة (`Break-Glass Override`)، وحذف/عكس العمليات المالية.
5. **`StateViews`:** حالات موحدة لـ `SkeletonLoading`، `EmptyState` (مع CTA مناسب للصلاحية)، و`ErrorBoundary / ProblemDetailsAlert`.
6. **`CommandPalette` & Keyboard Shortcuts:** `Ctrl+K` بحث عالمي، `Alt+N` مريض/زيارة جديدة، `Alt+S` حفظ مسودة، `Esc` إغلاق الدرج الجانبي.

---

## 3. Five Flagship Workspace Layouts

### 1. Executive & Operations Dashboard
- شريط KPIs علوي (إجمالي المرضى اليوم، الحجوزات، المنتظرون، حالات الطوارئ الحرجة، نسبة إشغال الأسرة، إيرادات وتحصيلات اليوم).
- لوحة تنبيهات حرجة فورية (نتائج معمل غير مُقرّ بها، موافقات تأمين/خصم معلقة، أصناف قريبة الانتهاء).
- Widgets قابلة للتخصيص والترتيب حسب دور المستخدم (Executive / Medical Director / Finance / Nursing).

### 2. Unified Patient EMR Screen (360° Patient View)
- `PatientIdentityBanner` ثابت في الأعلى مع زر `QR Patient ID` وشارة `Allergies`.
- تبويبات منظمة: `Overview & Timeline` · `Encounters` · `Problems & Allergies` · `Orders & Labs` · `Radiology & PACS` · `Medications` · `IPD / Surgeries` · `Documents & Consents` · `Billing & Insurance`.
- كل سجل معتمد يظهر بشارة توقيع الطبيب + زر `Add Amendment` (بدون تعديل النص الأصلي).

### 3. Doctor Workspace (Zero-Clutter Consultation Cockpit)
- لوحة يسرى/يمنى (حسب RTL): قائمة المواعيد والمرضى المنتظرين مع ألوان الفرز ووقت الانتظار.
- مساحة وسطى: `SOAP Clinical Note` بقوالب ذكية حسب التخصص + بحث سريع في `ICD-10` + لوحة طلبات موحدة (`CPOE`: تحاليل/أشعة/أدوية مع فحص فوري للتداخلات) + زر **Sign & Close Visit**.

### 4. Nursing Station & Ward Board
- عرض تفاعلي لأسرة العنبر (خريطة الأسرة بألوان الحالة) + قائمة المرضى المعيّنين للممرض.
- جدول `MAR` زمني واضح (Due Now / Overdue / Given / Held) مع التحقق بالباركود (`5 Rights`)، إدخال سريع للعلامات الحيوية و`I/O` ومقاييس `Morse/Braden` وملخص تسليم الوردية (`Shift Handover`).

### 5. Reception & Queue Desk
- شاشة واحدة عالية السرعة (`< 30s` لتسجيل الوصول): البحث الذكي عن مريض ← تسجيل جديد مع فحص التكرار الفوري ← حجز/Walk-in ← التحقق من أهلية التأمين ← إصدار تذكرة انتظار (`Queue Ticket`) ← تسجيل دفعة/تأمين مبدئي.
