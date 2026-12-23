import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useList, useListState } from '@/shared/api/hooks';
import type { AuditLog } from '@/shared/api/types';
import { formatDateTime } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Modal } from '@/shared/ui/dialog';
import { Page } from '@/shared/ui/page';
import { Facts } from '@/shared/ui/surface';
import { FilterDate, FilterSelect, ListView } from '@/shared/ui/table';

const schoolActions = [
  'auth.login', 'auth.switch_school', 'member.invited', 'member.invitation_resent', 'member.invitation_revoked', 'member.joined', 'member.roles_changed',
  'member.status_changed', 'role.created', 'role.updated', 'role.deleted', 'branch.created', 'branch.updated', 'school.created', 'school.profile_updated',
  'school.logo_updated', 'school.settings_updated', 'school.activated', 'school.suspended', 'subscription.changed', 'subscription.past_due', 'subscription.expired',
  'support.granted', 'support.access', 'support.revoked', 'support_ticket.opened', 'support_ticket.updated',
  'academic_session.created', 'academic_session.updated', 'academic_session.started', 'academic_session.closed', 'class.created', 'class.updated',
  'class.deleted', 'class.subjects_changed', 'section.created', 'section.updated', 'section.deleted', 'teacher.assigned',
  'teacher.unassigned', 'subject.created', 'subject.updated', 'subject.deleted', 'stream.created', 'stream.updated',
  'stream.deleted', 'holiday.created', 'holiday.updated', 'holiday.deleted',
  'student.admitted', 'student.updated', 'student.moved', 'student.left', 'student.returned', 'student.graduated',
  'student.imported', 'student.exported', 'student.consent_changed', 'student.guardian_added', 'student.guardian_changed', 'student.guardian_removed',
  'student.photo_changed', 'student.photo_deleted', 'student_document.added', 'student_document.checked', 'student_document.deleted', 'guardian.updated',
  'section.roll_numbers_assigned', 'enquiry.created', 'enquiry.updated', 'enquiry.converted', 'application.created', 'application.updated',
  'application.submitted', 'application.verified', 'application.assessed', 'application.approved', 'application.rejected', 'application.withdrawn',
  'application.enrolled', 'document_requirement.created', 'document_requirement.updated', 'document_requirement.deleted', 'attendance.marked', 'attendance.correction_requested',
  'attendance.corrected', 'attendance.correction_rejected', 'attendance.exported', 'promotion.run', 'report.exported',
] as const;
const platformActions = [
  'school.created', 'school.activated', 'school.suspended', 'subscription.changed', 'plan.updated', 'plan.modules_changed', 'support.granted', 'support.access', 'support.revoked', 'support_ticket.updated',
  'auth.login', 'auth.login_failed', 'auth.logout_all', 'auth.mfa_enabled', 'auth.mfa_recovery_regenerated', 'auth.password_changed', 'auth.password_reset',
] as const;

export const SchoolAuditPage = () => <AuditTrail path="/audit-logs" actions={schoolActions} titleKey="nav.audit" purpose="audit.purpose" dates />;
export const PlatformAuditPage = () => <AuditTrail path="/platform/audit-logs" actions={platformActions} titleKey="nav.platformAudit" purpose="audit.platformPurpose" />;

function AuditTrail({ path, actions, titleKey, purpose, dates }: {
  path: string; actions: readonly string[]; titleKey: 'nav.audit' | 'nav.platformAudit'; purpose: 'audit.purpose' | 'audit.platformPurpose'; dates?: boolean;
}) {
  const { t, i18n } = useTranslation();
  const state = useListState(['action', 'from', 'to']);
  const query = useList<AuditLog>(path, state.params);
  const [shown, setShown] = useState<AuditLog | null>(null);
  const describe = (action: string) => {
    const key = `actions.${action.replaceAll('.', '_')}`;
    return i18n.exists(key) ? t(key as 'actions.auth_login') : action;
  };
  const who = (log: AuditLog) => log.actor?.name ?? t('audit.system');
  return (
    <Page title={t(titleKey)} purpose={t(purpose)}>
      <ListView caption={t(titleKey)} query={query} state={state} empty={{ title: t('audit.empty'), text: t(purpose) }}
        filters={<>
          <FilterSelect state={state} name="action" label={t('audit.action')} all={t('common.all')} options={actions.map((action) => [action, describe(action)])} />
          {dates && <><FilterDate state={state} name="from" label={t('audit.from')} /><FilterDate state={state} name="to" label={t('audit.to')} /></>}
        </>}
        columns={[
          { key: 'action', header: t('audit.action'), cell: (log) => describe(log.action) },
          { key: 'who', header: t('audit.who'), cell: who },
          { key: 'when', header: t('audit.when'), cell: (log) => formatDateTime(log.created_at) },
          { key: 'details', header: t('audit.details'), align: 'right', cell: (log) => <Button variant="secondary" size="sm" aria-label={t('audit.viewNamed', { action: describe(log.action), time: formatDateTime(log.created_at) })} onClick={() => setShown(log)}>{t('common.view')}</Button> },
        ]} />
      <Modal open={shown !== null} onOpenChange={() => setShown(null)} title={shown ? describe(shown.action) : ''}>
        {shown && (
          <div className="space-y-5">
            <Facts items={[[t('audit.who'), who(shown)], [t('audit.when'), formatDateTime(shown.created_at)], [t('audit.ip'), shown.ip_address], [t('errors.reference'), <code key="id" className="text-sm break-all">{shown.correlation_id}</code>]]} />
            <Changes log={shown} />
          </div>
        )}
      </Modal>
    </Page>
  );
}

const show = (value: unknown) => (value === null || value === undefined || value === '' ? '—' : typeof value === 'object' ? JSON.stringify(value) : String(value));

function Changes({ log }: { log: AuditLog }) {
  const { t } = useTranslation();
  const keys = [...new Set([...Object.keys(log.before ?? {}), ...Object.keys(log.after ?? {})])];
  if (keys.length === 0) return <p className="text-muted">{t('audit.noChanges')}</p>;
  return (
    <div className="overflow-x-auto" tabIndex={0} role="region" aria-label={t('audit.changes')}>
      <table className="w-full text-left text-sm">
        <thead><tr className="border-b border-line">{(['field', 'before', 'after'] as const).map((key) => <th key={key} scope="col" className="py-2 pr-3">{t(`audit.${key}`)}</th>)}</tr></thead>
        <tbody>{keys.map((key) => (
          <tr key={key} className="border-b border-line align-top last:border-0">
            <th scope="row" className="py-2 pr-3 font-medium">{key}</th><td className="py-2 pr-3 break-words">{show(log.before?.[key])}</td><td className="py-2 break-words">{show(log.after?.[key])}</td>
          </tr>))}
        </tbody>
      </table>
    </div>
  );
}
