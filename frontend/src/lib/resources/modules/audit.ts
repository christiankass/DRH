import type { ModuleDef } from "../types";

export const AUDIT_ACTIONS = ["create", "update", "delete", "view", "export", "approve", "reject", "login", "logout", "permission_change", "cross_org_access", "sync", "security"] as const;
export const AUDIT_SOURCES = ["app", "db", "edge", "api"] as const;
export const EDGE_STATUSES = ["provisioning", "active", "disabled", "retired"] as const;
export const BATCH_STATUSES = ["received", "processing", "acknowledged", "partially_rejected", "failed"] as const;

/** Lot L14 : journal d'audit et serveurs Edge (M18). */
export const auditModules: ModuleDef[] = [
  {
    key: "audit",
    view: "audit.view",
    pages: [{ key: "log", href: "" }],
    resources: [
      {
        key: "nodes", api: "/edge-nodes", label: "label", view: "edge.manage", manage: "edge.manage",
        fields: [
          { name: "code", type: "text", required: true, max: 30, createOnly: true },
          { name: "name", type: "text", required: true, max: 150 },
          { name: "site_id", type: "reference", source: "sites", required: true },
          { name: "expected_sync", type: "checkbox", defaultValue: true, help: true },
          { name: "status", type: "select", options: "edge_status", values: ["active", "disabled", "retired"] },
        ],
        columns: [
          { key: "code" }, { key: "name" }, { key: "site", kind: "ref", label: "site_id" }, { key: "status", kind: "badge", options: "edge_status" },
          { key: "last_synced_until", kind: "datetime" }, { key: "sync_lag_hours", kind: "number" }, { key: "events_to_process", kind: "number" },
          { key: "software_version" },
        ],
        filters: [
          { name: "status", type: "select", options: "edge_status", values: EDGE_STATUSES },
          { name: "site_id", type: "reference", source: "sites" },
        ],
      },
      {
        key: "batches", api: "/sync-batches", label: "label", view: "edge.manage", manage: "edge.manage",
        creatable: false, editable: false, deletable: false, fields: [],
        columns: [
          { key: "received_at", kind: "datetime" }, { key: "node", kind: "ref", label: "edge_node_id" }, { key: "item_count", kind: "number" },
          { key: "accepted_count", kind: "number" }, { key: "duplicate_count", kind: "number" }, { key: "rejected_count", kind: "number" },
          { key: "status", kind: "badge", options: "batch_status" },
        ],
        filters: [
          { name: "edge_node_id", type: "reference", source: "edge-nodes" },
          { name: "status", type: "select", options: "batch_status", values: BATCH_STATUSES },
        ],
      },
    ],
  },
];
