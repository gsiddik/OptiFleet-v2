import { useEffect, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { apiClient, extractApiError, type ApiErrorShape } from '../../../api/client';
import { FormField, inputStyle } from '../../../components/FormField';
import { Modal } from '../../../components/Modal';
import { StatusBadge } from '../../../components/StatusBadge';
import { Table, type Column } from '../../../components/Table';
import { Toolbar } from '../../../components/Toolbar';
import { EmptyState, ErrorState, LoadingState } from '../../../components/States';
import { SelectWorkshopModal } from '../../../components/SelectWorkshopModal';
import { useApiList } from '../../../hooks/useApiList';
import { useAuth } from '../../../auth/AuthContext';
import type { MaintenanceRequestItem, Workshop } from '../../../types';
import { statusLabel } from '../../../i18n/statusRegistry';
import { formatDateTime } from '../../../utils/date';
import { t } from '../../../i18n/i18n';

// NEED_INFORMATION is retired (see MaintenanceRequestService docblock) — omitted from the
// filter bar since no request can be in that status going forward, but the status itself
// still displays correctly via StatusBadge if a legacy record ever surfaces.
const STATUSES = ['', 'DRAFT', 'SUBMITTED', 'UNDER_REVIEW', 'APPROVED', 'WORK_ORDER_CREATED', 'REJECTED', 'CANCELLED'];

export function MaintenanceRequestListPage() {
  const { hasPermission } = useAuth();
  const navigate = useNavigate();
  const [status, setStatus] = useState('');
  const [reloadKey, setReloadKey] = useState(0);
  const [showCreate, setShowCreate] = useState(false);
  const [convertError, setConvertError] = useState<string | null>(null);
  const [workshopTarget, setWorkshopTarget] = useState<MaintenanceRequestItem | null>(null);
  const [converting, setConverting] = useState(false);
  const { data, loading, error } = useApiList<MaintenanceRequestItem>('/app/maintenance-requests', { status: status || undefined }, reloadKey);

  async function convertToWorkOrder(r: MaintenanceRequestItem, chosenWorkshopId?: string) {
    setConvertError(null);
    if (!chosenWorkshopId) {
      setWorkshopTarget(r);
      return;
    }
    setConverting(true);
    try {
      const res = await apiClient.post(`/app/maintenance-requests/${r.id}/work-order`, chosenWorkshopId ? { workshop_id: chosenWorkshopId } : {});
      setWorkshopTarget(null);
      navigate(`/app/work-orders/${res.data.data.id}`);
    } catch (err) {
      const apiError = extractApiError(err);
      if (apiError.status === 422 && apiError.errors?.workshop_id && !chosenWorkshopId) {
        setWorkshopTarget(r);
      } else {
        setConvertError(apiError.message);
      }
    } finally {
      setConverting(false);
    }
  }

  const columns: Column<MaintenanceRequestItem>[] = [
    { key: 'request_number', header: t('maintenance.fields.requestNumber'), render: (r) => <Link to={`/app/maintenance-requests/${r.id}`}>{r.request_number}</Link> },
    { key: 'vehicle', header: t('common.fields.vehicle'), render: (r) => r.vehicle?.registration_number ?? r.vehicle_id },
    { key: 'source_type', header: t('common.fields.source'), render: (r) => r.source_type },
    { key: 'priority', header: t('common.fields.priority'), render: (r) => r.priority },
    { key: 'status', header: t('common.fields.status'), render: (r) => <StatusBadge status={r.status} /> },
    { key: 'created_at', header: t('maintenance.fields.createdAt'), render: (r) => formatDateTime(r.created_at) },
    { key: 'submitted_by', header: t('maintenance.fields.submittedBy'), render: (r) => r.requested_by_user?.name ?? '—' },
    {
      key: 'actions',
      header: t('intelligence.fields.actions'),
      render: (r) =>
        r.status === 'APPROVED' && hasPermission('maintenance_request.convert_work_order') ? (
          <button className="btn-primary" style={{ padding: '4px 10px', fontSize: 12 }} onClick={() => convertToWorkOrder(r)}>
            {t('maintenance.actions.createWorkOrder')}
          </button>
        ) : (
          '—'
        ),
    },
  ];

  return (
    <div>
      <h1 style={{ fontSize: 22, marginBottom: 16 }}>{t('maintenance.titles.maintenanceRequests')}</h1>
      <div style={{ display: 'flex', gap: 4, marginBottom: 14, flexWrap: 'wrap' }}>
        {STATUSES.map((s) => (
          <button key={s} onClick={() => setStatus(s)} className={status === s ? 'btn-primary' : 'btn-secondary'} style={{ padding: '6px 12px', fontSize: 13 }}>
            {s ? statusLabel(s) : t('common.actions.all')}
          </button>
        ))}
      </div>
      <Toolbar
        actions={
          hasPermission('maintenance_request.create') ? (
            <button className="btn-primary" onClick={() => setShowCreate(true)}>
              {t('maintenance.actions.newRequest')}
            </button>
          ) : null
        }
      />
      {error && <ErrorState message={error} />}
      {convertError && <ErrorState message={convertError} />}
      {!error && loading && <LoadingState />}
      {!error && !loading && data.length === 0 && <EmptyState label={t('maintenance.empty.noMaintenanceRequestsFound')} />}
      {!error && !loading && data.length > 0 && <Table columns={columns} rows={data} />}

      <CreateRequestModal open={showCreate} onClose={() => setShowCreate(false)} onCreated={() => setReloadKey((k) => k + 1)} />
      <SelectWorkshopModal
        open={workshopTarget !== null}
        onClose={() => { setWorkshopTarget(null); setConvertError(null); }}
        onConfirm={(workshopId) => workshopTarget && convertToWorkOrder(workshopTarget, workshopId)}
        submitting={converting}
        error={convertError}
        initialWorkshopId={workshopTarget?.workshop_id ?? workshopTarget?.vehicle?.default_workshop_id}
      />
    </div>
  );
}

function CreateRequestModal({ open, onClose, onCreated }: { open: boolean; onClose: () => void; onCreated: () => void }) {
  const [vehicles, setVehicles] = useState<{ id: string; registration_number: string; default_workshop_id: string | null }[]>([]);
  const [workshops, setWorkshops] = useState<Workshop[]>([]);
  const [vehicleId, setVehicleId] = useState('');
  const [workshopId, setWorkshopId] = useState('');
  const [priority, setPriority] = useState('MEDIUM');
  const [complaint, setComplaint] = useState('');
  const [errors, setErrors] = useState<Record<string, string[]>>({});
  const [message, setMessage] = useState('');
  const [submitting, setSubmitting] = useState(false);

  useEffect(() => {
    if (!open) return;
    setMessage('');
    setErrors({});
    apiClient.get('/app/vehicles', { params: { per_page: 100 } }).then((res) => setVehicles(res.data.data));
    apiClient.get('/app/workshops', { params: { status: 'ACTIVE', per_page: 100 } }).then((res) => setWorkshops(res.data.data)).catch(() => setWorkshops([]));
  }, [open]);

  function handleVehicleChange(nextId: string) {
    setVehicleId(nextId);
    const v = vehicles.find((item) => item.id === nextId);
    if (v?.default_workshop_id) {
      setWorkshopId(v.default_workshop_id);
    }
  }

  async function submit() {
    setSubmitting(true);
    setErrors({});
    setMessage('');
    try {
      await apiClient.post('/app/maintenance-requests', {
        vehicle_id: vehicleId,
        workshop_id: workshopId || null,
        priority,
        complaint,
      });
      setWorkshopId('');
      setComplaint('');
      onCreated();
      onClose();
    } catch (err) {
      const apiError: ApiErrorShape = extractApiError(err);
      setErrors(apiError.errors ?? {});
      setMessage(apiError.errors ? '' : apiError.message);
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <Modal open={open} title={t('maintenance.modals.newMaintenanceRequest')} onClose={onClose}>
      <FormField label={t('common.fields.vehicle')} errors={errors.vehicle_id} required>
        <select value={vehicleId} onChange={(e) => handleVehicleChange(e.target.value)} style={inputStyle}>
          <option value="">{t('common.fields.select')}</option>
          {vehicles.map((v) => (
            <option key={v.id} value={v.id}>
              {v.registration_number}
            </option>
          ))}
        </select>
      </FormField>
      <FormField label={t('common.fields.workshop')} errors={errors.workshop_id}>
        <select value={workshopId} onChange={(e) => setWorkshopId(e.target.value)} style={inputStyle}>
          <option value="">{t('common.fields.select')}</option>
          {workshops.map((w) => (
            <option key={w.id} value={w.id}>
              {w.name} ({w.code})
            </option>
          ))}
        </select>
      </FormField>
      <FormField label={t('common.fields.priority')} errors={errors.priority}>
        <select value={priority} onChange={(e) => setPriority(e.target.value)} style={inputStyle}>
          {['LOW', 'MEDIUM', 'HIGH', 'URGENT'].map((p) => (
            <option key={p} value={p}>
              {p}
            </option>
          ))}
        </select>
      </FormField>
      <FormField label={t('maintenance.fields.complaint')} errors={errors.complaint} required>
        <textarea value={complaint} onChange={(e) => setComplaint(e.target.value)} style={{ ...inputStyle, minHeight: 80 }} />
      </FormField>
      {message && <ErrorState message={message} />}
      <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 8, marginTop: 20 }}>
        <button className="btn-secondary" onClick={onClose}>
          {t('common.actions.cancel')}
        </button>
        <button className="btn-primary" disabled={submitting || !vehicleId || !complaint} onClick={submit}>
          {t('common.actions.create')}
        </button>
      </div>
    </Modal>
  );
}
