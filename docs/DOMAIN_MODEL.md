# DOMAIN_MODEL — Bounded Contexts, Aggregates, Events & Dependency Map

> **Goal:** تعريف حدود كل Domain من الـ 30 وحدة بوضوح تام: ماذا يملك (`Aggregates`)، ماذا ينشر (`Domain Events`)، ما العقود التي يقدّمها (`Contracts`)، وما الاعتماديات المسموح بها (DAG بدون أي اعتماديات دائرية).

---

## 1. Module Dependency Map (Strict Directed Acyclic Graph)

**القاعدة الذهبية:** السهم يشير إلى **تبعية العقد/الحدث فقط (Contract / Published Event)**، وليس وصولاً مباشراً لجداول أو Models الوحدة المستهدفة. يُمنع أي مسار دائري (Circular Dependency) وتتم مراقبة ذلك آلياً عبر `Deptrac`.

```mermaid
flowchart BT
    SHARED["Shared Kernel\n(Money, TenantId, Outbox, Exceptions)"]

    subgraph L1["Layer 1 — Core Platform (Phase 1)"]
        TEN["01 Tenancy"]
        IDN["02 Identity & RBAC"]
        AUD["03 Audit & Compliance"]
        DOC["04 Documents"]
        NTF["05 Notifications"]
    end

    subgraph L2["Layer 2 — Patient & Clinical Core (Phase 2)"]
        PAT["06 Patient & MPI"]
        OPD["07 OPD & Scheduling"]
        EMR["08 EMR & Clinical Docs"]
        ORD["09 Orders (CPOE)"]
    end

    subgraph L3["Layer 3 — Acute & Inpatient Care (Phase 3)"]
        IPD["10 IPD & Beds"]
        ER["11 Emergency (ER)"]
        NUR["12 Nursing & MAR"]
        ICU["13 ICU"]
        OR["14 Surgery (OR)"]
    end

    subgraph L4["Layer 4 — Diagnostics & Pharmacy (Phase 4-5)"]
        LIS["15 Laboratory (LIS)"]
        RIS["16 Radiology (RIS)"]
        PACS["17 PACS/DICOM"]
        PHARM["18 Pharmacy"]
    end

    subgraph L5["Layer 5 — Revenue Cycle & Accounting (Phase 5)"]
        BILL["19 Billing (RCM)"]
        INS["20 Insurance"]
        ACC["21 Accounting (GL)"]
    end

    subgraph L6["Layer 6 — Operations & Workforce (Phase 6)"]
        INV["22 Inventory"]
        PROC["23 Procurement"]
        HR["24 HR"]
        PAY["25 Payroll"]
        SUP["26 Ambulance/Rehab/Diet"]
        AST["27 Assets & Maintenance"]
    end

    subgraph L7["Layer 7 — Governance, BI & External (Phase 7)"]
        QUAL["28 Quality & Safety"]
        BI["29 BI & Reports"]
        INT["30 Portal & Interop (FHIR/HL7)"]
    end

    L1 --> SHARED
    L2 --> L1
    L3 --> L2
    L4 --> L2
    PACS --> RIS
    PHARM --> INV
    L5 --> L2
    BILL -. "Events" .-> L3
    BILL -. "Events" .-> L4
    BILL --> INS
    ACC -. "Events" .-> BILL
    ACC -. "Events" .-> PROC
    ACC -. "Events" .-> PAY
    PROC --> INV
    PAY --> HR
    L6 --> L1
    SUP --> L2
    L7 -. "Read Contracts / Events" .-> L2
    L7 -. "Read Contracts / Events" .-> L4
    L7 -. "Read Contracts / Events" .-> L5
    L7 -. "Read Contracts / Events" .-> L6
```

---

## 2. Complete 30-Domain Bounded Context Catalog

### Pillar A — Core Platform (Phase 1)

| # | Domain | Core Aggregates & Entities | Key Domain Services | Published Domain Events |
| :-: | :--- | :--- | :--- | :--- |
| 01 | **Tenancy** | `Organization`, `Hospital`, `Branch`, `Department`, `FacilityUnit`, `TenantSetting` | `TenantResolver`, `HierarchyValidator` | `OrganizationCreated`, `HospitalCreated`, `BranchConfigured`, `DepartmentStatusChanged` |
| 02 | **Identity** | `User`, `Role`, `Permission`, `RolePermission`, `UserScopeAssignment`, `MfaSecret`, `UserSession`, `BreakGlassSession` | `PermissionEvaluator`, `ScopeFilterBuilder`, `MfaVerifier` | `UserCreated`, `RolePermissionsUpdated`, `MfaEnabled`, `BreakGlassActivated`, `SessionRevoked` |
| 03 | **Audit** | `AuditLog` (immutable), `PhiAccessLog` (immutable), `LoginAttempt`, `PatientConsent` | `AuditHashChainer`, `ConsentVerifier` | `AuditAnomalyDetected` |
| 04 | **Documents** | `StoredDocument`, `DocumentVersion`, `DocumentAccessLog` | `PrivateStorageSigner`, `VirusScanHook`, `RetentionScheduler` | `DocumentUploaded`, `DocumentVersionAdded`, `DocumentAccessed` |
| 05 | **Notifications** | `NotificationTemplate`, `NotificationMessage`, `DeliveryAttempt`, `NotificationPreference`, `EscalationRule` | `ChannelRouter` (In-App/Email/SMS/WhatsApp/Push), `RetryScheduler` | `NotificationDelivered`, `NotificationDeliveryFailed`, `EscalationTriggered` |

### Pillar B — Patient & Clinical Care (Phases 2–3)

| # | Domain | Core Aggregates & Entities | Key Domain Services | Published Domain Events |
| :-: | :--- | :--- | :--- | :--- |
| 06 | **Patient & MPI** | `Patient`, `PatientIdentifier` (MRN/NationalID/Passport), `PatientContact`, `PatientAllergy`, `PatientChronicCondition`, `PatientMergeRecord`, `PatientDeathRecord` | `MrnGenerator`, `ProbabilisticDuplicateDetector` (Trigram + DOB + Phone + NationalID), `ControlledPatientMerger`, `QrTokenGenerator` | `PatientRegistered`, `PatientDuplicateFlagged`, `PatientsMerged`, `PatientAllergyUpdated`, `PatientMarkedDeceased` |
| 07 | **OPD & Scheduling** | `Clinic`, `DoctorSchedule`, `ScheduleException`, `Appointment`, `WaitlistEntry`, `QueueTicket` | `SlotAvailabilityEngine`, `QueueDispatcher`, `NoShowProcessor` | `AppointmentBooked`, `AppointmentRescheduled`, `AppointmentCancelled`, `PatientCheckedIn`, `QueueTicketCalled` |
| 08 | **EMR** | `Encounter` (OPD/IPD/ER/DayCase), `VitalSign`, `ClinicalNote` (SOAP/Progress/Consult), `ClinicalAmendment`, `Diagnosis` (ICD-10), `ProblemListItem`, `DischargeSummary`, `ClinicalTemplate` | `ClinicalSignatureService`, `AmendmentWorkflowService`, `EncounterLifecycleGuard` | `EncounterOpened`, `VitalsRecorded`, `ClinicalNoteSigned`, `ClinicalNoteAmended`, `DiagnosisRecorded`, `EncounterClosed`, `DischargeSummarySigned` |
| 09 | **Orders (CPOE)** | `ServiceOrder`, `ServiceOrderItem`, `OrderStatusHistory`, `OrderSet` | `OrderRoutingService`, `DuplicateOrderDetector` | `ServiceOrderPlaced`, `OrderItemCancelled`, `OrderItemCompleted` |
| 10 | **IPD & Beds** | `AdmissionRequest`, `Admission`, `Ward`, `Room`, `Bed`, `BedMovement`, `BedCleaningTask`, `LeaveOfAbsence` | `BedAllocationLockService`, `LengthOfStayCalculator`, `BedTurnoverManager` | `AdmissionRequested`, `PatientAdmitted`, `BedReserved`, `BedTransferred`, `BedMarkedDirty`, `BedReady`, `BedDayAccrued`, `PatientDischarged` |
| 11 | **Emergency (ER)** | `ErVisit`, `TriageAssessment`, `TraumaRecord`, `ResuscitationRecord`, `ErObservation`, `ErProcedureTimestamp` | `EsiTriageEngine`, `News2Calculator` (Scale 1/2), `QsofaSepsisDetector`, `BeFastStrokeDetector`, `AnonymousPatientProvisioner` | `ErPatientArrived`, `TriageCompleted`, `CriticalSepsisOrStrokeAlerted`, `ErDispositionDecided` |
| 12 | **Nursing & MAR** | `NursingAssessment`, `NursingCarePlan`, `CarePlanTask`, `MedicationAdminRecord (MAR)`, `IntakeOutputRecord`, `WoundCareRecord`, `FallRiskScore` (Morse), `PressureInjuryScore` (Braden), `ShiftHandover` | `FiveRightsVerifier`, `FluidBalanceCalculator`, `ShiftHandoverValidator` | `MedicationAdministered`, `MedicationMissedOrRefused`, `HighFallRiskDetected`, `ShiftHandoverCompleted` |
| 13 | **ICU** | `IcuAdmission`, `MonitoringSnapshot`, `VentilatorSetting`, `InfusionChart`, `IcuClinicalScore` (APACHE II/SOFA/GCS) | `VentilatorWeaningTracker`, `IcuSeverityScorer`, `CriticalThresholdMonitor` | `IcuCriticalAlertRaised`, `InfusionRateChanged`, `IcuTransferInitiated` |
| 14 | **Operation Theatre (OR)** | `OperatingRoom`, `OperationRequest`, `SurgeryBooking`, `SurgicalTeamMember`, `AnesthesiaAssessment`, `PreOpChecklist`, `WhoSafetyChecklist` (Sign-In/Time-Out/Sign-Out), `IntraOpRecord`, `ImplantConsumableUsage`, `PostOpRecovery`, `OperationReport` | `OrConflictDetector`, `WhoChecklistGatekeeper`, `SurgicalCostCollector` | `SurgeryScheduled`, `SurgeryStarted`, `ImplantConsumed`, `SurgeryCompleted`, `SurgeryCancelledOrPostponed`, `OperationReportSigned` |

### Pillar C — Diagnostics & Pharmacy (Phases 4–5)

| # | Domain | Core Aggregates & Entities | Key Domain Services | Published Domain Events |
| :-: | :--- | :--- | :--- | :--- |
| 15 | **Laboratory (LIS)** | `LabTestCatalog`, `LabProfile`, `ReferenceRange` (Age/Sex/Unit), `Sample`, `SampleRejection`, `LabWorklist`, `LabResult`, `LabResultAmendment`, `LabQcRun`, `ReagentUsage` | `BarcodeGenerator`, `ReferenceRangeEvaluator`, `CriticalValuePanicDetector`, `TwoStepVerificationGuard` | `SampleCollected`, `SampleRejected`, `LabResultEntered`, `CriticalLabResultDetected`, `CriticalLabResultAcknowledged`, `LabResultApproved`, `LabResultAmended` |
| 16 | **Radiology (RIS)** | `ImagingCatalog`, `ImagingOrder`, `ImagingSchedule`, `PatientPrepChecklist`, `TechWorklistItem`, `ImagingReport` (Preliminary/Final), `ReportAddendum` | `ModalityScheduler`, `StructuredReportValidator`, `CriticalFindingNotifier` | `ImagingScheduled`, `ImagingAcquired`, `PreliminaryReportIssued`, `FinalImagingReportApproved`, `CriticalImagingFindingFlagged` |
| 17 | **PACS & DICOM** | `DicomStudy`, `DicomSeries`, `DicomInstanceRef`, `ModalityWorklistMessage` | `DicomwebClient`, `OhifViewerTokenService` | `DicomStudyLinked` |
| 18 | **Pharmacy** | `DrugMaster` (Generic/Brand/ATC/RxNorm), `DosageForm`, `DrugInteractionRule`, `Prescription`, `PrescriptionItem`, `DispensingRecord`, `DispensingBatchAllocation`, `PharmacyReturn`, `ControlledDrugRegisterEntry`, `SubstitutionPolicy` | `PharmacovigilanceEngine` (DDI/Allergy/CKD-EPI 2021/Fail-Closed/Break-Glass), `FefoBatchSelector`, `ControlledDrugBalanceGuard` | `PrescriptionVerified`, `MedicationDispensed`, `PartialDispenseRecorded`, `MedicationReturned`, `DrugSafetyOverrideLogged`, `ControlledDrugDispensed` |

### Pillar D — Revenue Cycle & Accounting (Phase 5)

| # | Domain | Core Aggregates & Entities | Key Domain Services | Published Domain Events |
| :-: | :--- | :--- | :--- | :--- |
| 19 | **Billing (RCM)** | `ChargeMasterItem`, `PriceList`, `PriceListItem`, `BillableCharge`, `Invoice`, `InvoiceLine`, `Payment`, `PatientDeposit`, `DiscountRequest`, `RefundRequest`, `CreditNote`, `CashierShift`, `CashierClosing` | `PricingResolutionEngine`, `SplitBillingCalculator`, `DiscountApprovalPolicy`, `CashierReconciliationService` | `ChargeCaptured`, `InvoiceFinalized`, `PaymentRecorded`, `DepositApplied`, `CreditNoteIssued`, `RefundDisbursed`, `CashierShiftClosed` |
| 20 | **Insurance** | `InsuranceCompany`, `CorporateContract`, `InsurancePolicy`, `CoverageRule`, `EligibilityCheck`, `PreAuthorization`, `InsuranceClaim`, `ClaimLine`, `ClaimRejection`, `ClaimResubmission`, `ContractSettlement` | `CoverageSplitEngine` (Co-pay / Deductible / Cap / Exclusions), `ClaimBatchBuilder`, `AgingCalculator` | `EligibilityVerified`, `PreAuthApproved`, `PreAuthDenied`, `ClaimSubmitted`, `ClaimRejected`, `ClaimSettled` |
| 21 | **Accounting (GL)** | `ChartOfAccount`, `CostCenter`, `RevenueCenter`, `FiscalYear`, `FiscalPeriod`, `JournalEntry`, `JournalLine`, `AccountMappingRule`, `BankAccount`, `BankReconciliation` | `DoubleEntryValidator` (Sum Debits === Sum Credits), `AutoJournalPoster`, `PeriodClosingGuard`, `FinancialStatementGenerator` (Trial Balance, P&L, Balance Sheet, Cash Flow) | `JournalEntryPosted`, `JournalEntryReversed`, `FiscalPeriodClosed` |

### Pillar E — Operations & Workforce (Phase 6)

| # | Domain | Core Aggregates & Entities | Key Domain Services | Published Domain Events |
| :-: | :--- | :--- | :--- | :--- |
| 22 | **Inventory** | `ItemMaster`, `Warehouse`, `StoreLocation`, `ItemBatch`, `StockBalance`, `StockMovement`, `StockTransfer`, `StockAdjustment`, `StocktakeSession`, `DepartmentRequisition` | `FefoAllocator`, `WeightedAverageValuationService`, `ReorderThresholdMonitor`, `ExpiryScanner` | `StockReceived`, `StockIssued`, `StockTransferred`, `StockAdjusted`, `LowStockAlerted`, `BatchNearExpiryAlerted` |
| 23 | **Procurement** | `Vendor`, `VendorEvaluation`, `PurchaseRequest`, `Rfq`, `VendorQuotation`, `ComparativeSheet`, `PurchaseOrder`, `GoodsReceiptNote (GRN)`, `VendorInvoice`, `VendorPayment` | `ThreeWayMatchService` (PO ↔ GRN ↔ Vendor Invoice), `ApprovalChainService` | `PurchaseOrderApproved`, `GoodsReceived`, `VendorInvoiceApproved`, `VendorPaymentExecuted` |
| 24 | **HR** | `Employee`, `JobPosition`, `EmploymentContract`, `ShiftPattern`, `RosterAssignment`, `AttendanceLog`, `LeaveRequest`, `OvertimeRecord`, `CredentialLicense`, `DoctorPrivilege`, `Appraisal`, `TrainingRecord` | `WorkforceProviderContract` (Native/External), `CredentialExpiryMonitor`, `PrivilegeValidator` | `EmployeeOnboarded`, `DoctorPrivilegeUpdated`, `LicenseExpiringSoon`, `AttendanceApproved` |
| 25 | **Payroll** | `SalaryStructure`, `AllowanceDeductionRule`, `EmployeeLoan`, `PayrollRun`, `Payslip`, `PayrollCostAllocation` | `PayrollCalculationEngine`, `CostCenterAllocator` | `PayrollRunApproved`, `PayrollPostedToGl` |
| 26 | **Support Clinical** | `AmbulanceVehicle`, `AmbulanceDispatch`, `AmbulanceTrip`, `VehicleMaintenanceLog`, `RehabAssessment`, `TherapyPlan`, `TherapySession`, `TherapyPackage`, `DietOrder`, `PatientDietPlan`, `MealSchedule`, `KitchenDistribution` | `AllergyDietSafetyGuard`, `FleetAvailabilityEngine`, `PackageSessionTracker` | `AmbulanceTripCompleted`, `TherapySessionCompleted`, `DietOrderUpdated` |
| 27 | **Assets & Maintenance** | `FixedAsset`, `BiomedicalEquipment`, `PmSchedule`, `MaintenanceWorkOrder`, `CalibrationCertificate`, `DepreciationEntry` | `DowntimeTracker`, `DepreciationCalculator`, `CalibrationComplianceGuard` | `EquipmentCalibrationDue`, `EquipmentDowntimeStarted`, `WorkOrderClosed` |

### Pillar F — Governance, BI & Interoperability (Phase 7)

| # | Domain | Core Aggregates & Entities | Key Domain Services | Published Domain Events |
| :-: | :--- | :--- | :--- | :--- |
| 28 | **Quality & Safety** | `IncidentReport`, `AdverseEvent`, `NearMiss`, `RootCauseAnalysis`, `CapaAction`, `PatientComplaint`, `SatisfactionSurvey`, `InfectionControlCase`, `ClinicalAudit`, `QualityIndicator`, `AccreditationChecklist` | `CapaEscalationService`, `InfectionClusterDetector` | `SentinelEventReported`, `CapaOverdueAlerted` |
| 29 | **BI & Reporting** | `ReportDefinition`, `ScheduledReport`, `DashboardLayout`, `KpiDefinition`, `ReportExportJob` | `DynamicReportQueryEngine` (Tenant & Permission Scoped), `ExcelPdfExporter` | `ScheduledReportGenerated` |
| 30 | **Portal & Interop** | `PortalAccount`, `FamilyProxyConsent`, `IntegrationEndpoint`, `IntegrationLog`, `WebhookSubscription`, `WebhookDelivery`, `ExternalCodeMapping` (ICD-10/LOINC/SNOMED/RxNorm) | `FhirR4Mapper`, `Hl7V2ParserGenerator`, `WebhookDispatcher`, `PaymentGatewayAdapter` | `ExternalMessageProcessed`, `IntegrationFailureEscalated` |

---

## 3. Clinical Deterministic Engines (Migrated from `shifa-ai-hospital` Baseline)

يتم تحويل المحركات الحتمية المختبرة مسبقاً إلى Domain Services داخل Laravel 12 مع Golden Unit Tests:
- **`Emergency/Domain/Services/ClinicalTriageEngine`:** `NEWS2` (Scale 1 & Scale 2 COPD hypercapnic), `ESI 1–5`, `qSOFA`, `BE-FAST` Stroke Screen, `ACS` Chest Pain Flag.
- **`Pharmacy/Domain/Services/PharmacovigilanceEngine`:** فحص `Allergy` + `Cross-Sensitivity` + `Drug-Drug Interaction (DDI)` + `CKD-EPI 2021` (eGFR) + `Cockcroft-Gault` (CrCl) + قاعدة **Fail-Closed** (يمنع الصرف عند نقص بيانات الكلى أو التداخل الحرج إلا عبر **Break-Glass Audited Override** بمبرر مكتوب وصلاحية طبيب/صيدلي معتمد).
- **`Laboratory/Domain/Services/ReferenceRangeEvaluator`:** تقييم القيم المرجعية حسب العمر والجنس + كشف `Critical Panic Values` وتفعيل بروتوكول الإقرار الإلزامي (`Hard-Stop Readback`).
