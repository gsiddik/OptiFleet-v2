import { useEffect, useState } from 'react';
import { apiClient } from '../api/client';
import { FormField, inputStyle } from './FormField';
import { Modal } from './Modal';
import { ErrorState } from './States';
import { t as tt } from '../i18n/i18n';
import type { Workshop } from '../types';

export function SelectWorkshopModal({
  open,
  onClose,
  onConfirm,
  submitting,
  error,
  initialWorkshopId,
}: {
  open: boolean;
  onClose: () => void;
  onConfirm: (workshopId: string) => void;
  submitting?: boolean;
  error?: string | null;
  initialWorkshopId?: string | null;
}) {
  const [workshops, setWorkshops] = useState<Workshop[]>([]);
  const [workshopId, setWorkshopId] = useState('');

  useEffect(() => {
    if (!open) return;
    setWorkshopId(initialWorkshopId ?? '');
    apiClient
      .get('/app/workshops', { params: { status: 'ACTIVE', per_page: 100 } })
      .then((res) => setWorkshops(res.data.data))
      .catch(() => setWorkshops([]));
  }, [open, initialWorkshopId]);

  return (
    <Modal open={open} title={tt('common.fields.workshop')} onClose={onClose}>
      <FormField label={tt('common.fields.workshop')} required>
        <select value={workshopId} onChange={(e) => setWorkshopId(e.target.value)} style={inputStyle}>
          <option value="">{tt('common.fields.select')}</option>
          {workshops.map((w) => (
            <option key={w.id} value={w.id}>
              {w.name} ({w.code})
            </option>
          ))}
        </select>
      </FormField>
      {error && <ErrorState message={error} />}
      <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 8, marginTop: 20 }}>
        <button className="btn-secondary" onClick={onClose}>
          {tt('common.actions.cancel')}
        </button>
        <button className="btn-primary" disabled={submitting || !workshopId} onClick={() => onConfirm(workshopId)}>
          {tt('common.actions.create')}
        </button>
      </div>
    </Modal>
  );
}
