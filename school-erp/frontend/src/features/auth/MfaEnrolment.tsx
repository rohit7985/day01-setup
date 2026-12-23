import { useQuery } from '@tanstack/react-query';
import { Copy } from 'lucide-react';
import { QRCodeSVG } from 'qrcode.react';
import { useId, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { z } from 'zod';
import { api } from '@/shared/api/client';
import { Button } from '@/shared/ui/button';
import { Form, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { Loaded } from '@/shared/ui/states';
import { Notice } from '@/shared/ui/surface';

const schema = z.object({ code: z.string().trim().regex(/^\d{6}$/) });

/** Scan, confirm with a code, then save the recovery codes, which are shown only now. */
export function MfaEnrolment({ onFinished }: { onFinished: () => void }) {
  const { t } = useTranslation();
  const [codes, setCodes] = useState<string[] | null>(null);
  // Each start makes a new secret, so it runs once per opening and is never reused from the cache.
  const attempt = useId();
  const setup = useQuery({
    queryKey: ['mfa-setup', attempt], staleTime: Infinity, gcTime: 0, refetchOnWindowFocus: false, refetchOnReconnect: false,
    queryFn: async () => (await api.post<{ data: { secret: string; otpauth_uri: string } }>('/auth/mfa/setup')).data,
  });
  const form = useSchemaForm(schema, { code: '' });

  if (codes) return <RecoveryCodes codes={codes} onDone={onFinished} />;
  return (
    <Loaded query={setup}>
      {({ secret, otpauth_uri: uri }) => (
        <Form form={form} onSubmit={async (values) => setCodes((await api.post<{ data: { recovery_codes: string[] } }>('/auth/mfa/enable', values)).data.recovery_codes)}>
          <ol className="list-decimal space-y-4 pl-5">
            <li>{t('mfa.stepApp')}</li>
            <li>
              {t('mfa.stepScan')}
              <div className="mt-3 w-fit rounded-lg border border-line bg-white p-3"><QRCodeSVG value={uri} size={176} title={t('mfa.qrTitle')} /></div>
              <p className="mt-2 text-sm text-muted">{t('mfa.manual')}</p>
              <code className="font-semibold break-all select-all">{secret.match(/.{1,4}/g)?.join(' ')}</code>
            </li>
            <li>{t('mfa.stepCode')}</li>
          </ol>
          <TextField name="code" label={t('fields.mfaCode')} inputMode="numeric" autoComplete="one-time-code" maxLength={6} className="max-w-60" />
          <SubmitButton>{t('mfa.turnOn')}</SubmitButton>
        </Form>
      )}
    </Loaded>
  );
}

export function RecoveryCodes({ codes, onDone }: { codes: string[]; onDone: () => void }) {
  const { t } = useTranslation();
  const [saved, setSaved] = useState(false);
  const copy = async () => {
    try {
      await navigator.clipboard.writeText(codes.join('\n'));
      toast.success(t('mfa.copied'));
    } catch {
      toast.error(t('mfa.copyFailed'));
    }
  };
  return (
    <div className="space-y-5">
      <Notice tone="amber">{t('mfa.codesIntro')}</Notice>
      <ul aria-label={t('mfa.codesTitle')} className="grid grid-cols-2 gap-2 rounded-lg border border-line bg-raised p-4 font-mono select-all">{codes.map((code) => <li key={code}>{code}</li>)}</ul>
      <Button variant="secondary" onClick={() => void copy()}><Copy aria-hidden />{t('mfa.copy')}</Button>
      <label className="flex min-h-11 items-center gap-3"><input type="checkbox" className="size-5 accent-primary" checked={saved} onChange={(event) => setSaved(event.target.checked)} />{t('mfa.saved')}</label>
      <Button disabled={!saved} onClick={onDone}>{t('mfa.finish')}</Button>
    </div>
  );
}
