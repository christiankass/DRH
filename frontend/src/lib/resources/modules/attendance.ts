import type { ModuleDef } from "../types";

export const DAY_STATUSES = ["present", "late", "absent", "on_leave", "on_mission", "holiday", "rest_day", "incomplete", "excused"] as const;
export const CLOCK_EVENT_TYPES = ["check_in", "check_out", "break_start", "break_end", "authorized_exit", "return", "other"] as const;
export const CAPTURE_METHODS = ["fingerprint", "face", "rfid", "nfc", "pin", "web", "manual", "import"] as const;
export const EVENT_VALIDATION = ["pending", "valid", "duplicate", "unmatched", "rejected"] as const;
const DAYS = ["mon", "tue", "wed", "thu", "fri", "sat", "sun"] as const;

/** Lot L05 : temps de travail, plannings et présences (M07). */
export const attendanceModules: ModuleDef[] = [
  {
    key: "attendance",
    view: "attendance.view",
    pages: [{ key: "overview", href: "" }],
    resources: [
      {
        key: "days", api: "/attendance-summaries", label: "work_date", view: "attendance.view", manage: "attendance.adjust",
        creatable: false, editable: false, deletable: false,
        fields: [],
        columns: [
          { key: "employee", kind: "employee" }, { key: "work_date", kind: "date" }, { key: "day_status", kind: "badge", options: "day_status" },
          { key: "first_in_at", kind: "datetime" }, { key: "last_out_at", kind: "datetime" }, { key: "worked_minutes", kind: "number" },
          { key: "late_minutes", kind: "number" }, { key: "overtime_minutes", kind: "number" }, { key: "status", kind: "badge", options: "status" },
        ],
        filters: [
          { name: "employee_id", type: "reference", source: "employees" }, { name: "department_id", type: "reference", source: "departments" },
          { name: "from", type: "date" }, { name: "to", type: "date" },
          { name: "day_status", type: "select", options: "day_status", values: DAY_STATUSES }, { name: "unvalidated", type: "checkbox" },
        ],
        actions: [{ key: "validate", path: "validate", permission: "attendance.adjust", when: ["to_validate"] }],
      },
      {
        key: "events", api: "/attendance-events", label: "event_type", view: "attendance.view", manage: "attendance.adjust",
        editable: false, deletable: false,
        fields: [
          { name: "employee_id", type: "reference", source: "employees", required: true },
          { name: "event_type", type: "select", options: "clock_event_type", values: CLOCK_EVENT_TYPES, required: true },
          { name: "occurred_at", type: "datetime", required: true },
          { name: "site_id", type: "reference", source: "sites" },
          { name: "justification", type: "textarea", required: true, help: true },
        ],
        columns: [
          { key: "employee", kind: "employee" }, { key: "event_type", kind: "badge", options: "clock_event_type", label: "clock_event_type" },
          { key: "occurred_at", kind: "datetime" }, { key: "capture_method", kind: "badge", options: "capture_method" },
          { key: "external_user_ref" }, { key: "status", kind: "badge", options: "event_validation", label: "validation_status" },
        ],
        filters: [
          { name: "employee_id", type: "reference", source: "employees" }, { name: "from", type: "date" }, { name: "to", type: "date" },
          { name: "validation_status", type: "select", options: "event_validation", values: EVENT_VALIDATION },
          { name: "capture_method", type: "select", options: "capture_method", values: CAPTURE_METHODS },
        ],
        actions: [
          { key: "match", path: "match", permission: "attendance.adjust", when: ["unmatched"], fields: [{ name: "employee_id", type: "reference", source: "employees", required: true }] },
          { key: "adjust", path: "adjust", permission: "attendance.adjust", when: ["valid", "duplicate"], fields: [
            { name: "adjustment_type", type: "select", options: "adjustment_type", values: ["void_event", "change_time", "change_type"], required: true },
            { name: "corrected_occurred_at", type: "datetime" },
            { name: "corrected_event_type", type: "select", options: "clock_event_type", values: CLOCK_EVENT_TYPES },
            { name: "reason", type: "textarea", required: true },
          ] },
        ],
      },
      {
        key: "adjustments", api: "/attendance-adjustments", label: "adjustment_type", view: "attendance.view", manage: "attendance.adjust",
        fields: [
          { name: "employee_id", type: "reference", source: "employees", required: true, createOnly: true },
          { name: "adjustment_type", type: "select", options: "adjustment_type", values: ["add_event", "excuse"], required: true, createOnly: true, help: true },
          { name: "work_date", type: "date", required: true },
          { name: "corrected_occurred_at", type: "datetime" },
          { name: "corrected_event_type", type: "select", options: "clock_event_type", values: CLOCK_EVENT_TYPES },
          { name: "reason", type: "textarea", required: true },
        ],
        columns: [
          { key: "employee", kind: "employee" }, { key: "work_date", kind: "date" }, { key: "adjustment_type", kind: "badge", options: "adjustment_type" },
          { key: "corrected_occurred_at", kind: "datetime" }, { key: "reason" }, { key: "status", kind: "badge", options: "status" },
        ],
        filters: [
          { name: "employee_id", type: "reference", source: "employees" },
          { name: "status", type: "select", options: "status", values: ["requested", "approved", "rejected", "cancelled"] },
          { name: "from", type: "date" }, { name: "to", type: "date" },
        ],
        actions: [
          { key: "approve", path: "approve", permission: "attendance.adjust", when: ["requested"] },
          { key: "reject", path: "reject", permission: "attendance.adjust", when: ["requested"], danger: true },
          { key: "cancel", path: "cancel", permission: "attendance.adjust", when: ["requested"], danger: true, confirm: true },
        ],
      },
      {
        key: "overtime", api: "/overtime-records", label: "work_date", view: "attendance.view", manage: "attendance.adjust",
        fields: [
          { name: "employee_id", type: "reference", source: "employees", required: true, createOnly: true },
          { name: "work_date", type: "date", required: true },
          { name: "minutes", type: "number", required: true, min: 1, max: 1440 },
          { name: "overtime_type_id", type: "reference", source: "ref:overtime_type" },
        ],
        columns: [
          { key: "employee", kind: "employee" }, { key: "work_date", kind: "date" }, { key: "minutes", kind: "number" },
          { key: "overtime_type", kind: "ref", label: "overtime_type_id" }, { key: "source", kind: "badge", options: "overtime_source" },
          { key: "status", kind: "badge", options: "status" },
        ],
        filters: [
          { name: "employee_id", type: "reference", source: "employees" },
          { name: "status", type: "select", options: "status", values: ["pending", "approved", "rejected", "paid"] },
          { name: "from", type: "date" }, { name: "to", type: "date" },
        ],
        actions: [
          { key: "approve", path: "approve", permission: "attendance.adjust", when: ["pending"] },
          { key: "reject", path: "reject", permission: "attendance.adjust", when: ["pending"], danger: true },
        ],
      },
      {
        key: "absences", api: "/absence-records", label: "label", view: "attendance.view", manage: "attendance.adjust",
        fields: [
          { name: "employee_id", type: "reference", source: "employees", required: true, createOnly: true },
          { name: "absence_reason_id", type: "reference", source: "ref:absence_reason" },
          { name: "start_at", type: "datetime", required: true },
          { name: "end_at", type: "datetime", required: true },
          { name: "is_justified", type: "checkbox", defaultValue: false, help: true },
          { name: "is_paid", type: "checkbox", defaultValue: false },
          { name: "comment", type: "textarea" },
        ],
        columns: [
          { key: "employee", kind: "employee" }, { key: "absence_reason", kind: "ref", label: "absence_reason_id" },
          { key: "start_at", kind: "datetime" }, { key: "end_at", kind: "datetime" }, { key: "is_justified", kind: "bool" },
        ],
        filters: [{ name: "employee_id", type: "reference", source: "employees" }, { name: "from", type: "date" }, { name: "to", type: "date" }],
      },
      {
        key: "planning", api: "/shift-assignments", label: "label", view: "attendance.view", manage: "attendance.manage",
        fields: [
          { name: "employee_id", type: "reference", source: "employees", required: true, createOnly: true },
          { name: "work_shift_id", type: "reference", source: "work-shifts", required: true },
          { name: "work_date", type: "date", required: true },
          { name: "site_id", type: "reference", source: "sites" },
          { name: "team_id", type: "reference", source: "teams" },
          { name: "assignment_type", type: "select", options: "assignment_type", values: ["planned", "on_call", "mobilization", "replacement"], defaultValue: "planned" },
          { name: "status", type: "select", options: "status", values: ["planned", "confirmed", "completed", "cancelled"], defaultValue: "planned" },
        ],
        columns: [
          { key: "employee", kind: "employee" }, { key: "work_date", kind: "date" }, { key: "work_shift", kind: "ref", label: "work_shift_id" },
          { key: "starts_at", kind: "datetime" }, { key: "ends_at", kind: "datetime" }, { key: "team", kind: "ref", label: "team_id" },
          { key: "assignment_type", kind: "badge", options: "assignment_type" }, { key: "status", kind: "badge", options: "status" },
        ],
        filters: [
          { name: "employee_id", type: "reference", source: "employees" }, { name: "team_id", type: "reference", source: "teams" },
          { name: "site_id", type: "reference", source: "sites" }, { name: "from", type: "date" }, { name: "to", type: "date" },
        ],
      },
      {
        key: "schedules", api: "/work-schedules", label: "name", view: "attendance.view", manage: "attendance.manage", perPage: 500,
        fields: [
          { name: "code", type: "text", required: true, max: 30 },
          { name: "name", type: "i18n", required: true },
          { name: "schedule_type", type: "select", options: "schedule_type", values: ["standard", "night", "guard", "on_call", "rotation", "exceptional"], required: true },
          ...DAYS.map((d) => ({ name: `pattern_${d}`, type: "text" as const, max: 30, help: d === "mon" })),
          { name: "late_tolerance_minutes", type: "number", min: 0, max: 600, help: true },
          { name: "rotation_cycle_days", type: "number", min: 1, max: 366 },
          { name: "valid_from", type: "date" },
          { name: "valid_to", type: "date" },
          { name: "is_active", type: "checkbox", defaultValue: true },
        ],
        columns: [
          { key: "code" }, { key: "name", kind: "i18n" }, { key: "schedule_type", kind: "badge", options: "schedule_type" },
          ...DAYS.map((d) => ({ key: `pattern_${d}` })), { key: "late_tolerance_minutes", kind: "number" as const }, { key: "is_active", kind: "bool" as const },
        ],
      },
      {
        key: "shifts", api: "/work-shifts", label: "name", view: "attendance.view", manage: "attendance.manage", perPage: 500,
        fields: [
          { name: "work_schedule_id", type: "reference", source: "work-schedules", required: true, createOnly: true },
          { name: "code", type: "text", required: true, max: 30, help: true },
          { name: "name", type: "i18n", required: true },
          { name: "start_time", type: "time", required: true },
          { name: "end_time", type: "time", required: true },
          { name: "break_minutes", type: "number", min: 0, max: 600, defaultValue: 0 },
          { name: "duration_minutes", type: "number", min: 1, max: 1440, help: true },
          { name: "is_guard", type: "checkbox", defaultValue: false },
        ],
        columns: [
          { key: "work_schedule", kind: "ref", label: "work_schedule_id" }, { key: "code" }, { key: "name", kind: "i18n" },
          { key: "start_time" }, { key: "end_time" }, { key: "duration_minutes", kind: "number" }, { key: "crosses_midnight", kind: "bool" }, { key: "is_guard", kind: "bool" },
        ],
        filters: [{ name: "work_schedule_id", type: "reference", source: "work-schedules" }],
      },
      {
        key: "employee-schedules", api: "/employee-schedules", label: "label", view: "attendance.view", manage: "attendance.manage",
        fields: [
          { name: "employee_id", type: "reference", source: "employees", required: true, createOnly: true },
          { name: "work_schedule_id", type: "reference", source: "work-schedules", required: true },
          { name: "start_date", type: "date", required: true },
          { name: "end_date", type: "date" },
        ],
        columns: [{ key: "employee", kind: "employee" }, { key: "work_schedule", kind: "ref", label: "work_schedule_id" }, { key: "start_date", kind: "date" }, { key: "end_date", kind: "date" }],
        filters: [{ name: "employee_id", type: "reference", source: "employees" }, { name: "work_schedule_id", type: "reference", source: "work-schedules" }],
      },
      {
        key: "teams", api: "/teams", label: "name", view: "attendance.view", manage: "attendance.manage", perPage: 500,
        fields: [
          { name: "code", type: "text", required: true, max: 30 },
          { name: "name", type: "i18n", required: true },
          { name: "team_type", type: "select", options: "team_type", values: ["rotation_team", "emergency_cell", "rapid_response", "project", "other"], required: true },
          { name: "department_id", type: "reference", source: "departments" },
          { name: "is_active", type: "checkbox", defaultValue: true },
        ],
        columns: [
          { key: "code" }, { key: "name", kind: "i18n" }, { key: "team_type", kind: "badge", options: "team_type" },
          { key: "department", kind: "ref", label: "department_id" }, { key: "members_count", kind: "number" }, { key: "is_active", kind: "bool" },
        ],
      },
      {
        key: "team-members", api: "/team-members", label: "label", view: "attendance.view", manage: "attendance.manage",
        fields: [
          { name: "team_id", type: "reference", source: "teams", required: true, createOnly: true },
          { name: "employee_id", type: "reference", source: "employees", required: true, createOnly: true },
          { name: "team_role", type: "text", max: 60 },
          { name: "start_date", type: "date", required: true },
          { name: "end_date", type: "date" },
          { name: "availability", type: "select", options: "availability", values: ["available", "on_call", "unavailable", "deployed"], defaultValue: "available" },
        ],
        columns: [
          { key: "team", kind: "ref", label: "team_id" }, { key: "employee", kind: "employee" }, { key: "team_role" },
          { key: "start_date", kind: "date" }, { key: "end_date", kind: "date" }, { key: "availability", kind: "badge", options: "availability" },
        ],
        filters: [
          { name: "team_id", type: "reference", source: "teams" },
          { name: "availability", type: "select", options: "availability", values: ["available", "on_call", "unavailable", "deployed"] },
        ],
      },
      {
        key: "holidays", api: "/public-holidays", label: "name", view: "attendance.view", manage: "attendance.manage",
        fields: [
          { name: "holiday_date", type: "date", required: true },
          { name: "name", type: "i18n", required: true },
          { name: "province_id", type: "reference", source: "provinces", help: true },
        ],
        columns: [{ key: "holiday_date", kind: "date" }, { key: "name", kind: "i18n" }, { key: "province", kind: "ref", label: "province_id" }, { key: "is_national", kind: "bool" }],
        filters: [{ name: "year", type: "text" }],
      },
      {
        key: "devices", api: "/attendance-devices", label: "code", view: "attendance.view", manage: "attendance.manage", perPage: 500,
        fields: [
          { name: "code", type: "text", required: true, max: 30 },
          { name: "site_id", type: "reference", source: "sites", required: true },
          { name: "capture_method", type: "select", options: "device_capture", values: ["fingerprint", "face", "rfid", "nfc", "pin", "multi"], required: true, help: true },
          { name: "vendor", type: "text", max: 60 },
          { name: "model", type: "text", max: 60 },
          { name: "serial_number", type: "text", max: 100 },
          { name: "protocol", type: "text", max: 30 },
          { name: "timezone", type: "text", max: 50 },
          { name: "status", type: "select", options: "status", values: ["active", "maintenance", "disabled", "retired"], defaultValue: "active" },
        ],
        columns: [
          { key: "code" }, { key: "site", kind: "ref", label: "site_id" }, { key: "capture_method", kind: "badge", options: "device_capture" },
          { key: "vendor" }, { key: "model" }, { key: "last_event_at", kind: "datetime" }, { key: "status", kind: "badge", options: "status" },
        ],
      },
      {
        key: "enrollments", api: "/device-enrollments", label: "external_user_ref", view: "attendance.view", manage: "attendance.manage",
        fields: [
          { name: "employee_id", type: "reference", source: "employees", required: true, createOnly: true },
          { name: "attendance_device_id", type: "reference", source: "attendance-devices", createOnly: true, help: true },
          { name: "external_user_ref", type: "text", required: true, max: 60, createOnly: true },
          { name: "revoked", type: "checkbox", defaultValue: false },
        ],
        columns: [
          { key: "employee", kind: "employee" }, { key: "external_user_ref" }, { key: "attendance_device", kind: "ref", label: "attendance_device_id" },
          { key: "enrolled_at", kind: "datetime" }, { key: "revoked", kind: "bool" },
        ],
        filters: [{ name: "employee_id", type: "reference", source: "employees" }, { name: "attendance_device_id", type: "reference", source: "attendance-devices" }],
      },
    ],
  },
];
