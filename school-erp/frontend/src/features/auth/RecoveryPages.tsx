import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, useLocation } from 'react-router-dom';
import { z } from 'zod';
import { api } from '@/shared/api/client';
import { refreshSession } from '@/shared/api/queryClient';
import i18n from '@/shared/i18n';
import { Button } from '@/shared/ui/button';
import { Form, PasswordField, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { Loaded, Message } from '@/shared/ui/states';
import { Facts } from '@/shared/ui/surface';
import { AuthLayout } from './AuthLayout';

const forgotSchema = z.object({ email: z.email().max(190) });

/** Two matching entries of a new password. The server judges its strength. */
export const newPassword = {
  password: z.string().min(12).max(128),
  confirm: z.string().min(1),
};
export const passwordsMatch = (values: { password: string; confirm: string }) => values.password === values.confirm;
export const mismatch = { path: ['confirm'], error: () => i18n.t('validation.passwordMatch') };

function BackToLogin({ label }: { label: string }) {
  return <Button asChild><Link to="/login">{label}</Link></Button>;
}

export function ForgotPasswordPage() {
  const { t } = useTranslation();
  const [sent, setSent] = useState(false);
  const form = useSchemaForm(forgotSchema, { email: '' }, 'onSubmit');
  if (sent) return <AuthLayout title={t('forgot.sentTitle')} intro={t('forgot.sent')}><BackToLogin label={t('forgot.back')} /></AuthLayout>;
  return (
    <AuthLayout title={t('forgot.title')} intro={t('forgot.intro')}>
      <Form form={form} onSubmit={async (values) => { await api.post('/auth/password/forgot', values); setSent(true); }}>
        <TextField name="email" type="email" label={t('fields.email')} autoComplete="username" autoCapitalize="none" autoFocus />
        <div className="flex flex-wrap gap-3">
          <SubmitButton>{t('forgot.action')}</SubmitButton>
          <Button asChild variant="ghost"><Link to="/login">{t('forgot.back')}</Link></Button>
        </div>
      </Form>
    </AuthLayout>
  );
}

const resetSchema = z.object(newPassword).refine(passwordsMatch, mismatch);

// Emailed tokens arrive after "#", which browsers never send to a server or in a referrer.
const useLinkParams = () => new URLSearchParams(useLocation().hash.slice(1));

export function ResetPasswordPage() {
  const { t } = useTranslation();
  const link = useLinkParams();
  const [done, setDone] = useState(false);
  const form = useSchemaForm(resetSchema, { password: '', confirm: '' });
  const token = link.get('token');
  const email = link.get('email');
  if (done) return <AuthLayout title={t('reset.doneTitle')} intro={t('reset.done')}><BackToLogin label={t('login.action')} /></AuthLayout>;
  if (!token || !email) {
    return <AuthLayout title={t('reset.brokenTitle')} intro={t('reset.broken')}><Button asChild><Link to="/forgot-password">{t('forgot.action')}</Link></Button></AuthLayout>;
  }
  return (
    <AuthLayout title={t('reset.title')} intro={t('reset.intro', { email })}>
      <Form form={form} onSubmit={async ({ password }) => { await api.post('/auth/password/reset', { token, email, password }); setDone(true); }}>
        <input type="hidden" autoComplete="username" value={email} readOnly />
        <PasswordField name="password" label={t('fields.newPassword')} hint={t('fields.passwordHint')} autoComplete="new-password" />
        <PasswordField name="confirm" label={t('fields.confirmPassword')} autoComplete="new-password" />
        <SubmitButton>{t('reset.action')}</SubmitButton>
      </Form>
    </AuthLayout>
  );
}

interface Invitation { name: string; email: string; school: string; existing_account: boolean }

export function AcceptInvitePage() {
  const { t } = useTranslation();
  const token = useLinkParams().get('token') ?? '';
  const [accepted, setAccepted] = useState<string | null>(null);
  const query = useQuery({
    queryKey: ['invitation', token], enabled: token !== '', staleTime: Infinity,
    queryFn: async () => (await api.post<{ data: Invitation }>('/auth/invitations/preview', { token })).data,
  });
  if (accepted !== null) {
    return <AuthLayout title={t('invite.doneTitle')} intro={t('invite.done', { email: accepted })}><BackToLogin label={t('login.action')} /></AuthLayout>;
  }
  if (token === '') return <AuthLayout title={t('invite.brokenTitle')} intro={t('invite.broken')}><BackToLogin label={t('forgot.back')} /></AuthLayout>;
  return (
    <AuthLayout title={query.data ? t('invite.title', { school: query.data.school }) : t('invite.loadingTitle')}>
      {query.error ? <Message role="alert" title={t('invite.brokenTitle')} action={<BackToLogin label={t('forgot.back')} />}>{query.error.message}</Message>
        : <Loaded query={query}>{(invitation) => <AcceptForm token={token} invitation={invitation} onDone={() => { setAccepted(invitation.email); void refreshSession(); }} />}</Loaded>}
    </AuthLayout>
  );
}

const existingSchema = z.object({ password: z.string().min(1).max(128), confirm: z.string() });

function AcceptForm({ token, invitation, onDone }: { token: string; invitation: Invitation; onDone: () => void }) {
  const { t } = useTranslation();
  const known = invitation.existing_account;
  const form = useSchemaForm(known ? existingSchema : resetSchema, { password: '', confirm: '' });
  return (
    <Form form={form} onSubmit={async ({ password }) => {
      await api.post('/auth/accept-invite', { token, password, locale: i18n.resolvedLanguage });
      onDone();
    }}>
      <Facts items={[[t('fields.name'), invitation.name], [t('fields.email'), invitation.email]]} />
      <p>{t(known ? 'invite.existing' : 'invite.new')}</p>
      <input type="hidden" autoComplete="username" value={invitation.email} readOnly />
      {known ? <PasswordField name="password" label={t('fields.password')} autoComplete="current-password" /> : (
        <>
          <PasswordField name="password" label={t('fields.newPassword')} hint={t('fields.passwordHint')} autoComplete="new-password" />
          <PasswordField name="confirm" label={t('fields.confirmPassword')} autoComplete="new-password" />
        </>
      )}
      <SubmitButton>{t('invite.action')}</SubmitButton>
    </Form>
  );
}
