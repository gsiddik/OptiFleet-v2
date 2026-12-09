import { useCallback, useEffect, useState } from 'react';
import { apiClient, extractApiError } from '../api/client';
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
  const [loadingWorkshops, setLoadingWorkshops] = useState(false);
  const [workshopLoadError, setWorkshopLoadError] = useState<string | null>(null);

  const loadWorkshops = useCallback(async () => {
    setLoadingWorkshops(true);
    setWorkshopLoadError(null);
    try {
      const res = await apiClient.get('/app/workshops', { params: { status: 'ACTIVE', per_page: 100 } });
      setWorkshops(res.data.data);
    } catch (err) {
      setWorkshops([]);
      setWorkshopLoadError(extractApiError(err).message);
    } finally {
      setLoadingWorkshops(false);
    }
  }, []);

  useEffect(() => {
    if (!open) return;
    setWorkshopId(initialWorkshopId ?? '');
    void loadWorkshops();
  }, [open, initialWorkshopId, loadWorkshops]);

  return (
    <Modal open={open} title={tt('common.fields.workshop')} onClose={onClose}>
      <FormField label={tt('common.fields.workshop')} required>
        <select value={workshopId} onChange={(e) => setWorkshopId(e.target.value)} style={inputStyle} disabled={loadingWorkshops || workshopLoadError !== null}>
          <option value="">{tt('common.fields.select')}</option>
          {workshops.map((w) => (
            <option key={w.id} value={w.id}>
              {w.name} ({w.code})
            </option>
          ))}
        </select>
      </FormField>
      {workshopLoadError && (
        <>
          <ErrorState message={workshopLoadError} />
          <button className="btn-secondary" onClick={() => void loadWorkshops()} disabled={loadingWorkshops}>
            {tt('common.actions.retry')}
          </button>
        </>
      )}
      {error && <ErrorState message={error} />}
      <div style={{ display: 'flex', justifyContent: 'flex-end', gap: 8, marginTop: 20 }}>
        <button className="btn-secondary" onClick={onClose}>
          {tt('common.actions.cancel')}
        </button>
        <button className="btn-primary" disabled={submitting || loadingWorkshops || workshopLoadError !== null || !workshopId} onClick={() => onConfirm(workshopId)}>
          {tt('common.actions.create')}
        </button>
      </div>
    </Modal>
  );
}
