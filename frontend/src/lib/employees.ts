export type EmployeeRow = {
  id: string; employee_number: string; administrative_number: string | null; full_name: string; sex: "M" | "F";
  hire_date: string; lifecycle_status: string;
  department: { id: string; name_display: string } | null; position: { id: string; name_display: string } | null;
  job_grade: { id: string; code: string; name_display: string } | null; grade_step: number | null;
};

export type Ref = { id: string; code?: string; name_display: string } | null;

export type EmployeeDetail = {
  id: string; person_id: string; employee_number: string; administrative_number: string | null; service_card_number: string | null;
  full_name: string; last_name: string; middle_name: string | null; first_name: string | null; sex: "M" | "F";
  hire_date: string; seniority_date: string | null; lifecycle_status: string; exited_at: string | null; preferred_locale: string | null;
  administrative_situation: Ref; sensitive_visible: boolean;
  birth_date?: string | null; birth_place?: string | null; nationality_code?: string | null; id_document_type_code?: string | null;
  id_document_number?: string | null; marital_status_code?: string | null;
  current_assignment: { id: string; start_date: string; department: Ref; position: Ref; site: Ref; function_title: string | null;
    supervisor: { id: string; employee_number: string; full_name: string } | null } | null;
  current_grade: { id: string; code: string; name_display: string; step: number | null; since: string; category: Ref } | null;
  current_contract: { id: string; reference_number: string; start_date: string; end_date: string | null; status: string; type: { code: string; name_display: string } } | null;
  contacts: { id: string; contact_type: string; label: string | null; value: string; contact_name: string | null; relationship: string | null; is_primary: boolean }[];
  status_history: { id: string; lifecycle_status: string; start_date: string; end_date: string | null; reason: string | null; decision_reference: string | null }[];
  missing_documents: { document_type_id: string; code: string; name_display: string }[];
  account?: { id: string; email: string; display_name: string } | null;
};

export const LIFECYCLE = ["pre_hire", "active", "suspended", "exited"] as const;
