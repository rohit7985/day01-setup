import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { useQueryClient } from '@tanstack/react-query';
import { z } from 'zod';
import { MfaEnrolment, RecoveryCodes } from '@/features/auth/MfaEnrolment';
import { mismatch, newPassword, passwordsMatch } from '@/features/auth/RecoveryPages';
import { useSession, useSignOut } from '@/features/auth/session';
import { phone } from '@/features/school/profileFields';
import { api } from '@/shared/api/client';
import { useAction, useData } from '@/shared/api/hooks';
import { refreshSession } from '@/shared/api/queryClient';
import type { Session } from '@/shared/api/types';
import { formatDateTime } from '@/shared/lib/format';
import { deviceName } from '@/shared/lib/browser';
import { Button } from '@/shared/ui/button';
import { Confirm, Modal } from '@/shared/ui/dialog';
import { Form, PasswordField, SelectField, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { Loaded } from '@/shared/ui/states';
import { Badge, Card } from '@/shared/ui/surface';

export function AccountPage() {
  const { t } = useTranslation();
  return (
    <Page title={t('app.account')} purpose={t('account.purpose')}>
      <div className="grid items-start gap-6 lg:grid-cols-2">
        <Profile /><Password /><TwoStep /><Sessions />
      </div>
    </Page>
  );
}

const profile = z.object({ name: z.string().trim().min(1).max(125), phone, locale: z.enum(['en', 'hi']) });

function Profile() {
  const { t, i18n } = useTranslation();
  const { user } = useSession();
  const form = useSchemaForm(profile, { name: user.name, phone: user.phone ?? '', locale: user.locale ?? (i18n.resolvedLanguage === 'hi' ? 'hi' : 'en') });
  return (
    <Card title={t('account.profile')} description={user.email}>
      <Form form={form} onSubmit={async (values) => { await api.patch('/auth/profile', values); await refreshSession(); toast.success(i18n.t('account.saved')); }}>
        <TextField name="name" label={t('fields.fullName')} autoComplete="name" />
        <TextField name="phone" type="tel" label={t('fields.phone')} autoComplete="tel" optional />
        <SelectField name="locale" label={t('account.language')} options={[['en', t('languages.en')], ['hi', t('languages.hi')]]} />
        <SubmitButton>{t('account.save')}</SubmitButton>
      </Form>
    </Card>
  );
}

const password = z.object({ current_password: z.string().min(1).max(128), ...newPassword }).refine(passwordsMatch, mismatch);

function Password() {
  const { t } = useTranslation();
  const { user } = useSession();
  const client = useQueryClient();
  const form = useSchemaForm(password, { current_password: '', password: '', confirm: '' });
  return (
    <Card title={t('account.password')} description={t('account.passwordHint')}>
      <Form form={form} onSubmit={async (values) => {
        await api.post('/auth/password/change', { current_password: values.current_password, password: values.password });
        form.reset();
        await client.invalidateQueries({ queryKey: ['/auth/tokens'] });
        toast.success(t('account.passwordChanged'));
      }}>
        <input type="hidden" autoComplete="username" value={user.email} readOnly />
        <PasswordField name="current_password" label={t('fields.currentPassword')} autoComplete="current-password" />
        <PasswordField name="password" label={t('fields.newPassword')} hint={t('fields.passwordHint')} autoComplete="new-password" />
        <PasswordField name="confirm" label={t('fields.confirmPassword')} autoComplete="new-password" />
        <SubmitButton>{t('account.changePassword')}</SubmitButton>
      </Form>
    </Card>
  );
}

const confirmation = z.object({ password: z.string().min(1).max(128) });

function PasswordCheck({ action, danger, onSubmit }: { action: string; danger?: boolean; onSubmit: (password: string) => Promise<unknown> }) {
  const { t } = useTranslation();
  const form = useSchemaForm(confirmation, { password: '' });
  return <Form form={form} onSubmit={(values) => onSubmit(values.password)}><PasswordField name="password" label={t('fields.currentPassword')} autoComplete="current-password" /><SubmitButton danger={danger}>{action}</SubmitButton></Form>;
}

function TwoStep() {
  const { t } = useTranslation();
  const { user, is_platform_admin: isPlatformAdmin } = useSession();
  const [step, setStep] = useState<'enrol' | 'disable' | 'codes' | null>(null);
  const [codes, setCodes] = useState<string[] | null>(null);
  const close = () => { setStep(null); setCodes(null); };
  const titles = { enrol: t('mfa.turnOn'), disable: t('mfa.turnOff'), codes: t('mfa.newCodes') };
  return (
    <Card title={t('mfa.title')} description={t('mfa.intro')} actions={<Badge tone={user.mfa_enabled ? 'green' : 'amber'}>{t(user.mfa_enabled ? 'mfa.on' : 'mfa.off')}</Badge>}>
      <div className="flex flex-wrap gap-3">
        {user.mfa_enabled ? <>
          <Button variant="secondary" onClick={() => setStep('codes')}>{t('mfa.newCodes')}</Button>
          {!isPlatformAdmin && <Button variant="secondary" onClick={() => setStep('disable')}>{t('mfa.turnOff')}</Button>}
        </> : <Button onClick={() => setStep('enrol')}>{t('mfa.turnOn')}</Button>}
      </div>
      <Modal open={step !== null} onOpenChange={(open) => !open && close()} title={step ? titles[step] : ''} description={step === 'disable' ? t('mfa.offHint') : step === 'codes' ? t('mfa.newCodesHint') : undefined}>
        {step === 'enrol' && <MfaEnrolment onFinished={() => { close(); void refreshSession(); }} />}
        {step === 'disable' && <PasswordCheck danger action={t('mfa.turnOff')} onSubmit={async (value) => { await api.post('/auth/mfa/disable', { password: value }); close(); await refreshSession(); toast.success(t('mfa.turnedOff')); }} />}
        {step === 'codes' && (codes ? <RecoveryCodes codes={codes} onDone={close} />
          : <PasswordCheck action={t('mfa.newCodes')} onSubmit={async (value) => setCodes((await api.post<{ data: { recovery_codes: string[] } }>('/auth/mfa/recovery-codes', { password: value })).data.recovery_codes)} />)}
      </Modal>
    </Card>
  );
}

function Sessions() {
  const { t } = useTranslation();
  const query = useData<Session[]>('/auth/tokens');
  const revoke = useAction((id: number) => api.delete(`/auth/tokens/${id}`), { success: t('account.sessionEnded'), refresh: ['/auth/tokens'] });
  const signOut = useSignOut(true);
  return (
    <Card title={t('account.sessions')} description={t('account.sessionsHint')} actions={
      <Confirm trigger={<Button variant="secondary" size="sm">{t('account.signOutAll')}</Button>} title={t('account.signOutAll')} action={t('account.signOutAll')} onConfirm={() => signOut.mutateAsync()}>{t('account.signOutAllText')}</Confirm>}>
      <Loaded query={query}>
        {(sessions) => <ul className="divide-y divide-line">{sessions.map((session) => (
          <li key={session.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
            <div className="min-w-0">
              <p className="font-medium break-words">{deviceName(session.device)} {session.current && <Badge tone="green">{t('account.thisDevice')}</Badge>}</p>
              <p className="text-sm text-muted">{session.ip_address} · {t('account.lastUsed', { time: formatDateTime(session.last_used_at) })}</p>
            </div>
            {!session.current && <Button variant="secondary" size="sm" aria-label={t('account.endNamed', { device: deviceName(session.device) })} busy={revoke.isPending && revoke.variables === session.id} onClick={() => revoke.mutate(session.id)}>{t('account.end')}</Button>}
          </li>))}</ul>}
      </Loaded>
    </Card>
  );
}
