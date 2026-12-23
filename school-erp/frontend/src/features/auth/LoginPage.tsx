import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, Navigate, useSearchParams } from 'react-router-dom';
import { z } from 'zod';
import { homeOf } from '@/app/guards';
import { api, ApiError } from '@/shared/api/client';
import { refreshSession } from '@/shared/api/queryClient';
import { Button } from '@/shared/ui/button';
import { Form, PasswordField, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { AuthLayout } from './AuthLayout';
import { useMe } from './session';

const credentials = z.object({ email: z.email().max(190), password: z.string().min(1).max(128) });
type Credentials = z.output<typeof credentials>;

/** Only paths inside this app: never another site that a crafted link names. */
export function safeNext(next: string | null): string | null {
  if (next === null || !/^\/(?![/\\])/.test(next)) return null;
  return new URL(next, location.origin).origin === location.origin ? next : null;
}

export function LoginPage() {
  const { t } = useTranslation();
  const { data: me } = useMe();
  const [search] = useSearchParams();
  const [pending, setPending] = useState<Credentials | null>(null);
  const form = useSchemaForm(credentials, { email: '', password: '' }, 'onSubmit');

  if (me) return <Navigate to={me.mfa_setup_required ? homeOf(me) : safeNext(search.get('next')) ?? homeOf(me)} replace />;
  if (pending) return <CodeStep credentials={pending} onBack={() => setPending(null)} />;

  const submit = async (values: Credentials) => {
    try {
      await api.post('/auth/login', values);
    } catch (error) {
      if (error instanceof ApiError && error.code === 'mfa-required') return setPending(values);
      throw error;
    }
    await refreshSession();
  };

  return (
    <AuthLayout title={t('login.title')} intro={t('login.intro')}>
      <Form form={form} onSubmit={submit}>
        <TextField name="email" type="email" label={t('fields.email')} autoComplete="username" inputMode="email" autoCapitalize="none" autoFocus />
        <PasswordField name="password" label={t('fields.password')} autoComplete="current-password" />
        <SubmitButton className="w-full">{t('login.action')}</SubmitButton>
        <Link to="/forgot-password" className="inline-flex min-h-11 items-center font-medium text-primary underline underline-offset-4">{t('login.forgot')}</Link>
      </Form>
    </AuthLayout>
  );
}

const codeSchema = z.object({ mfa_code: z.string().trim().regex(/^\d{6}$/) });
const recoverySchema = z.object({ recovery_code: z.string().trim().min(1).max(20) });

function CodeStep({ credentials: values, onBack }: { credentials: Credentials; onBack: () => void }) {
  const { t } = useTranslation();
  const [recovery, setRecovery] = useState(false);
  const code = useSchemaForm(codeSchema, { mfa_code: '' }, 'onSubmit');
  const recoveryCode = useSchemaForm(recoverySchema, { recovery_code: '' }, 'onSubmit');
  const signIn = async (extra: object) => {
    await api.post('/auth/login', { ...values, ...extra });
    await refreshSession();
  };
  const links = (
    <div className="flex flex-wrap justify-between gap-x-4">
      <Button variant="ghost" className="-ml-4 text-primary" onClick={() => setRecovery(!recovery)}>{t(recovery ? 'login.useApp' : 'login.useRecovery')}</Button>
      <Button variant="ghost" className="-ml-4 text-primary" onClick={onBack}>{t('login.otherAccount')}</Button>
    </div>
  );
  return (
    <AuthLayout title={t('login.codeTitle')} intro={t(recovery ? 'login.recoveryIntro' : 'login.codeIntro')}>
      {recovery ? (
        <Form key="recovery" form={recoveryCode} onSubmit={signIn}>
          <TextField name="recovery_code" label={t('fields.recoveryCode')} autoComplete="off" autoCapitalize="none" spellCheck={false} autoFocus />
          <SubmitButton className="w-full">{t('login.action')}</SubmitButton>{links}
        </Form>
      ) : (
        <Form key="code" form={code} onSubmit={signIn}>
          <TextField name="mfa_code" label={t('fields.mfaCode')} inputMode="numeric" autoComplete="one-time-code" maxLength={6} autoFocus />
          <SubmitButton className="w-full">{t('login.action')}</SubmitButton>{links}
        </Form>
      )}
    </AuthLayout>
  );
}
