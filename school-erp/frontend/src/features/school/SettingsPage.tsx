import { useQueryClient } from '@tanstack/react-query';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { z } from 'zod';
import { useCanChange } from '@/features/auth/session';
import { api } from '@/shared/api/client';
import { useData } from '@/shared/api/hooks';
import { refreshSession } from '@/shared/api/queryClient';
import i18n from '@/shared/i18n';
import { CheckField, CheckGroup, Form, SelectField, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { Loaded } from '@/shared/ui/states';
import { Card, Notice } from '@/shared/ui/surface';

interface Settings {
  'academic_year.start_month': number; working_days: string[]; 'school_day.start': string; 'school_day.end': string;
  'locale.default': string; 'documents.language': string; 'notifications.absence_alerts': boolean; 'notifications.fee_reminders': boolean;
  'attendance.cutoff_days': number; 'attendance.late_counts_as': string; 'attendance.leave_counts_as': string; 'admissions.assessment': boolean;
}
const days = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as const;
const months = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12] as const;
const time = z.string().regex(/^\d{2}:\d{2}$/);

const schema = z.object({
  startMonth: z.coerce.number().int().min(1).max(12), workingDays: z.array(z.string()).min(1), dayStart: time, dayEnd: time,
  locale: z.string(), documents: z.string(), absence: z.boolean(), fees: z.boolean(),
  cutoff: z.coerce.number().int().min(0).max(14), late: z.string(), leave: z.string(), assessment: z.boolean(),
}).refine((values) => values.dayEnd > values.dayStart, { path: ['dayEnd'], error: () => i18n.t('validation.dayEnd') });

export function SettingsPage() {
  const { t } = useTranslation();
  const query = useData<Settings>('/school/settings');
  return <Page title={t('nav.settings')} purpose={t('settings.purpose')}><Loaded query={query} rows={8}>{(settings) => <SettingsForm settings={settings} />}</Loaded></Page>;
}

function SettingsForm({ settings }: { settings: Settings }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const editable = useCanChange()('school.settings.update');
  const form = useSchemaForm(schema, {
    startMonth: settings['academic_year.start_month'], workingDays: settings.working_days, dayStart: settings['school_day.start'], dayEnd: settings['school_day.end'],
    locale: settings['locale.default'], documents: settings['documents.language'], absence: settings['notifications.absence_alerts'], fees: settings['notifications.fee_reminders'],
    cutoff: settings['attendance.cutoff_days'], late: settings['attendance.late_counts_as'], leave: settings['attendance.leave_counts_as'], assessment: settings['admissions.assessment'],
  });
  return (
    <Form form={form} onSubmit={async (values) => {
      const { data } = await api.put<{ data: Settings }>('/school/settings', { settings: {
        'academic_year.start_month': values.startMonth, working_days: days.filter((day) => values.workingDays.includes(day)),
        'school_day.start': values.dayStart, 'school_day.end': values.dayEnd, 'locale.default': values.locale, 'documents.language': values.documents,
        'notifications.absence_alerts': values.absence, 'notifications.fee_reminders': values.fees,
        'attendance.cutoff_days': values.cutoff, 'attendance.late_counts_as': values.late, 'attendance.leave_counts_as': values.leave, 'admissions.assessment': values.assessment,
      } satisfies Settings });
      client.setQueryData(['/school/settings'], data);
      await Promise.all([client.invalidateQueries({ queryKey: ['/dashboard'] }), refreshSession()]);
      toast.success(t('settings.saved'));
    }}>
      {!editable && <Notice>{t('settings.viewOnly')}</Notice>}
      <fieldset disabled={!editable} className="space-y-6">
        <Card title={t('settings.calendar')}>
          <div className="space-y-5">
            <SelectField name="startMonth" label={t('settings.startMonth')} className="max-w-60" options={months.map((month) => [month, new Intl.DateTimeFormat(i18n.resolvedLanguage === 'hi' ? 'hi-IN' : 'en-IN', { month: 'long' }).format(new Date(2026, month - 1, 1))])} />
            <CheckGroup name="workingDays" label={t('settings.workingDays')} options={days.map((day) => [day, t(`days.${day}`)])} className="grid-cols-2 sm:grid-cols-4" />
            <div className="flex flex-wrap gap-4">
              <TextField name="dayStart" type="time" label={t('settings.dayStart')} className="w-40" />
              <TextField name="dayEnd" type="time" label={t('settings.dayEnd')} className="w-40" />
            </div>
          </div>
        </Card>
        <Card title={t('nav.attendance')}>
          <div className="grid gap-4 sm:grid-cols-2">
            <SelectField name="cutoff" label={t('settings.cutoff')} hint={t('settings.cutoffHint')} options={Array.from({ length: 15 }, (_, day) => [day, day === 0 ? t('settings.sameDay') : t('settings.daysLater', { count: day })])} />
            <SelectField name="late" label={t('settings.late')} options={[['present', t('settings.fullDay')], ['half_day', t('settings.halfDay')]]} />
            <SelectField name="leave" label={t('settings.leave')} hint={t('settings.leaveHint')} options={[['excluded', t('settings.notCounted')], ['absent', t('settings.asAbsent')]]} />
          </div>
        </Card>
        <Card title={t('nav.applications')}>
          <CheckField name="assessment" label={t('settings.assessment')} hint={t('settings.assessmentHint')} />
        </Card>
        <Card title={t('settings.language')}>
          <div className="grid gap-4 sm:grid-cols-2">
            <SelectField name="locale" label={t('settings.defaultLocale')} hint={t('settings.defaultLocaleHint')} options={[['en', t('languages.en')], ['hi', t('languages.hi')]]} />
            <SelectField name="documents" label={t('settings.documents')} hint={t('settings.documentsHint')} options={[['en', t('languages.en')], ['hi', t('languages.hi')], ['both', t('languages.both')]]} />
          </div>
        </Card>
        <Card title={t('settings.notifications')} description={t('settings.notificationsHint')}>
          <CheckField name="absence" label={t('settings.absence')} />
          <CheckField name="fees" label={t('settings.fees')} />
        </Card>
      </fieldset>
      {editable && <SubmitButton>{t('settings.save')}</SubmitButton>}
    </Form>
  );
}
