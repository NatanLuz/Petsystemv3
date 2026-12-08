import { useAuth } from "../auth/AuthContext";
import { can } from "../auth/permissions";
import React, { useEffect, useRef, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { useDebouncedValue } from "../useDebouncedValue";
import { DEFAULT_PAGE_SIZE } from "../listPagination";
import { EmptyState, ErrorState, LoadingSkeleton, Toast, useConfirmDialog } from "../../components/feedback/Feedback";
import AppointmentForm, { appointmentStatuses, formatAppointmentDate, formatAppointmentPrice } from "./AppointmentForm";
import api from "../../services/api";
import { createAppointment, deleteAppointment, listAppointments, updateAppointment } from "./appointmentService";

const fieldLabels = {
  pet_id: "Pet", service_id: "Serviço", scheduled_at: "Data/Hora",
  status: "Status", notes: "Observações", cancellation_reason: "Motivo", reschedule_reason: "Motivo do reagendamento",
};

function validationMessage(error) {
  const data = error.response?.data;
  const messages = Object.entries(fieldLabels).flatMap(([field, label]) => {
    const errors = data?.errors?.[field];
    return Array.isArray(errors) ? errors.filter((message) => typeof message === "string").map((message) => `${label}: ${message}`) : [];
  });
  const summary = typeof data?.message === "string" ? data.message : "Verifique os dados informados.";
  const serviceHint = data?.errors?.service_id ? " Revise o Serviço: para criar ou trocar, selecione um serviço ativo." : "";
  return `${summary} ${messages.join(" ")}${serviceHint}`.trim();
}

export default function AppointmentsPage() {
  const { user } = useAuth();
  const { confirm, dialog } = useConfirmDialog();
  const canCreate = can(user, "appointments.create");
  const canUpdate = can(user, "appointments.update");
  const canDelete = can(user, "appointments.delete");
  const canStartAttendance = can(user, "attendances.create");
  const canViewFinance = can(user, "dashboard.finance.view");
  const [appointments, setAppointments] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [submitting, setSubmitting] = useState(false);
  const [submitError, setSubmitError] = useState(null);
  const [fieldErrors, setFieldErrors] = useState({});
  const [editingAppointment, setEditingAppointment] = useState(null);
  const [deletingId, setDeletingId] = useState(null);
  const [deleteError, setDeleteError] = useState(null);
  const [isFormOpen, setIsFormOpen] = useState(false);
  const [formKey, setFormKey] = useState(0);
  const [optionsRevision, setOptionsRevision] = useState(0);
  const [loadRevision, setLoadRevision] = useState(0);
  const [searchTerm, setSearchTerm] = useState("");
  const [page, setPage] = useState(1);
  const debouncedSearch = useDebouncedValue(searchTerm);
  const [successMessage, setSuccessMessage] = useState(null);
  const [searchParams, setSearchParams] = useSearchParams();
  const dateFilter = searchParams.get('date') || '';
  const operationPending = useRef(false);
  const busy = submitting || deletingId !== null;

  const [vetFilter, setVetFilter] = useState('');
  const [veterinarians, setVeterinarians] = useState([]);
  const [vetError, setVetError] = useState(false);
  const [totals, setTotals] = useState({ records: 0, pages: 1 });

  useEffect(() => {
    let active = true;
    api.get('/veterinarians').then(({ data }) => {
      if (active) { setVeterinarians(data); setVetError(false); }
    }).catch(() => { if (active) setVetError(true); });
    return () => { active = false; };
  }, [loadRevision]);

  useEffect(() => {
    let active = true;
    setLoading(true);
    setError(null);
    listAppointments({ q: debouncedSearch || undefined, date: dateFilter || undefined,
      veterinarian_id: vetFilter || undefined, page, per_page: DEFAULT_PAGE_SIZE }).then((result) => {
      if (!active) return;
      if (page > result.last_page) { setPage(result.last_page); return; }
      setAppointments(result.data);
      setTotals({ records: result.total, pages: result.last_page });
    }).catch(() => {
      if (active) setError("Não foi possível carregar os agendamentos.");
    }).finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, [page, debouncedSearch, dateFilter, vetFilter, loadRevision]);

  function clearMessages() {
    setSubmitError(null);
    setFieldErrors({});
    setDeleteError(null);
    setSuccessMessage(null);
  }

  function openForm(appointment = null) {
    if (!(appointment ? canUpdate : canCreate)) return;
    if (operationPending.current) return;
    clearMessages();
    setEditingAppointment(appointment);
    setFormKey((key) => key + 1);
    setIsFormOpen(true);
  }

  function closeForm() {
    if (operationPending.current) return;
    setEditingAppointment(null);
    setIsFormOpen(false);
    setSubmitError(null);
  }

  async function handleSubmit(data) {
    if (!(editingAppointment ? canUpdate : canCreate)) return;
    if (operationPending.current) return;
    if (data.status === 'cancelled' && editingAppointment?.status !== 'cancelled') {
      operationPending.current = true;
      const confirmed = await confirm({
        title: 'Cancelar agendamento?',
        message: `Confirma o cancelamento do atendimento de ${editingAppointment?.pet?.name || 'pet indisponível'} em ${formatAppointmentDate(editingAppointment?.scheduled_at)}? Motivo: ${data.cancellation_reason || 'não informado'}.`,
        confirmLabel: 'Cancelar agendamento',
      });
      operationPending.current = false;
      if (!confirmed) return;
    }
    operationPending.current = true;
    setSubmitting(true);
    clearMessages();
    try {
      editingAppointment
        ? await updateAppointment(editingAppointment.id, data)
        : await createAppointment(data);
      setLoadRevision((value) => value + 1);
      setSuccessMessage(editingAppointment ? "Agendamento atualizado com sucesso." : "Agendamento cadastrado com sucesso.");
      setEditingAppointment(null);
      setIsFormOpen(false);
    } catch (requestError) {
      if (requestError.response?.status === 403) {
        setSubmitError(null);
      } else if (requestError.response?.status === 422) {
        setFieldErrors(requestError.response.data?.errors || {});
        setSubmitError(validationMessage(requestError));
        setOptionsRevision((value) => value + 1);
      } else if (requestError.response?.status === 404) {
        setSubmitError("O agendamento ou um registro relacionado não foi encontrado. Atualize a página para conferir os registros disponíveis.");
      } else {
        setSubmitError("Não foi possível salvar o agendamento. Tente novamente mais tarde.");
      }
    } finally {
      operationPending.current = false;
      setSubmitting(false);
    }
  }

  async function handleDelete(appointment) {
    if (!canDelete) return;
    if (operationPending.current) return;
    if (!(await confirm({
      title: 'Excluir agendamento?',
      message: `Excluir definitivamente o agendamento de ${appointment.pet?.name || "pet indisponível"} em ${formatAppointmentDate(appointment.scheduled_at)}? Esta ação não pode ser desfeita. Para apenas cancelar, edite o status para Cancelado.`,
      confirmLabel: 'Excluir agendamento',
    }))) return;
    operationPending.current = true;
    setDeletingId(appointment.id);
    clearMessages();
    try {
      await deleteAppointment(appointment.id);
      setLoadRevision((value) => value + 1);
      if (editingAppointment?.id === appointment.id) {
        setEditingAppointment(null);
        setIsFormOpen(false);
      }
      setSuccessMessage("Agendamento excluído com sucesso.");
    } catch (requestError) {
      if (requestError.response?.status === 403) return;
      setDeleteError(requestError.response?.status === 404
        ? "O agendamento não foi encontrado. Atualize a página para conferir a lista."
        : "Não foi possível excluir o agendamento. Tente novamente mais tarde.");
    } finally {
      operationPending.current = false;
      setDeletingId(null);
    }
  }

  return (
    <section className="clients-page">
      {dialog}
      <header className="clients-header">
        <div><p>Cadastre e gerencie os agendamentos do PetSystem.</p></div>
        {canCreate && (<button type="button" className="btn btn-primary clients-new-button" onClick={() => openForm()} disabled={busy || loading || !!error}>+ Novo Agendamento</button>)}
      </header>
      <Toast message={successMessage} />
      {isFormOpen && (editingAppointment ? canUpdate : canCreate) && <AppointmentForm veterinarians={veterinarians} key={formKey} initialData={editingAppointment} onSubmit={handleSubmit} onCancel={closeForm} submitting={submitting} disabled={deletingId !== null} optionsRevision={optionsRevision} fieldErrors={fieldErrors} />}
      {submitError && <Toast message={submitError} tone="error" />}
      {deleteError && <Toast message={deleteError} tone="error" />}
      <section className="clients-panel">
        <div className="clients-toolbar">
          <label className="clients-search-label" htmlFor="appointment-search">Buscar agendamentos</label>
          <input id="appointment-search" className="clients-search-input" type="search" placeholder="Buscar por pet, tutor, código, serviço, status ou data..." value={searchTerm} onChange={(event) => { setSearchTerm(event.target.value); setPage(1); }} />
          <label htmlFor="vet-filter">Veterinário</label>
          <select id="vet-filter" value={vetFilter} onChange={(e) => { setVetFilter(e.target.value); setPage(1); }}>
            <option value="">Todos</option>
            {veterinarians.map((v) => <option key={v.id} value={v.id}>{v.name}</option>)}
          </select>
          {vetError && <ErrorState message="Não foi possível carregar os veterinários." onRetry={() => setLoadRevision(v => v + 1)} />}
          <label className="clients-search-label" htmlFor="appointment-date-filter">Data</label>
          <input id="appointment-date-filter" className="clients-search-input" type="date" value={dateFilter} onChange={(event) => {
            setPage(1);
            const next = new URLSearchParams(searchParams);
            if (event.target.value) next.set('date', event.target.value); else next.delete('date');
            setSearchParams(next, { replace: true });
          }} />
        </div>
        {loading && <LoadingSkeleton label="Carregando agendamentos..." />}
        {!loading && error && <ErrorState message={error} onRetry={() => { setLoading(true); setError(null); setLoadRevision((value) => value + 1); }} />}
        {!loading && !error && appointments.length === 0 && <EmptyState message="Nenhum agendamento encontrado." actionLabel={canCreate ? 'Novo agendamento' : undefined} onAction={canCreate ? () => openForm() : undefined} />}
        {!loading && !error && appointments.length > 0 && <div className="clients-table-wrapper" role="region" aria-label="Tabela de agendamentos" tabIndex={0}>
          <table className="clients-table">
            <thead><tr><th>Data/Hora</th><th>Pet</th><th>Tutor</th><th>Serviço</th><th>Veterinário</th>{canViewFinance && <th>Valor</th>}<th>Status</th><th>Ações</th></tr></thead>
            <tbody>{appointments.map((appointment) => (
              <tr key={appointment.id}>
                <td>{formatAppointmentDate(appointment.scheduled_at)}</td>
                <td>{appointment.pet?.name || "Pet indisponível"}</td>
                <td>{appointment.pet?.client?.name || "Tutor indisponível"}</td>
                <td>{appointment.service?.name || "Serviço indisponível"}</td>
                <td>{appointment.veterinarian?.name || "Sem profissional"}</td>
                {canViewFinance && <td>{formatAppointmentPrice(appointment.price)}</td>}
                <td><span className={appointmentStatuses[appointment.status]?.className || "badge"}>{appointmentStatuses[appointment.status]?.label || "Status indisponível"}</span></td>
                <td><div className="clients-table-actions">
                  {canUpdate && !["in_progress", "completed"].includes(appointment.status) && (<button type="button" className="clients-action-button clients-action-edit" onClick={() => openForm(appointment)} disabled={busy}>Editar</button>)}
                  {canStartAttendance && appointment.status === "confirmed" && <Link className="clients-action-button clients-action-edit" to={`/attendances?appointment_id=${appointment.id}`}>Iniciar atendimento</Link>}
                  {canDelete && !["in_progress", "completed"].includes(appointment.status) && (<button type="button" className="clients-action-button clients-action-delete" onClick={() => handleDelete(appointment)} disabled={busy}>{deletingId === appointment.id ? "Excluindo..." : "Excluir"}</button>)}
                </div></td>
              </tr>
            ))}</tbody>
          </table>
        </div>}
        {!loading && !error && totals.pages > 1 && <nav className="clients-pagination" aria-label="Paginação de agendamentos"><span>{totals.records} agendamentos</span><button type="button" className="btn btn-secondary" onClick={() => setPage((current) => Math.max(1, current - 1))} disabled={page === 1}>Anterior</button><span>Página {page} de {totals.pages}</span><button type="button" className="btn btn-secondary" onClick={() => setPage((current) => Math.min(totals.pages, current + 1))} disabled={page === totals.pages}>Próxima</button></nav>}
      </section>
    </section>
  );
}
