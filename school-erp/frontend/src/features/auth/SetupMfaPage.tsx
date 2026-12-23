import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Navigate } from 'react-router-dom';
import { refreshSession } from '@/shared/api/queryClient';
import { Button } from '@/shared/ui/button';
import { AuthLayout } from './AuthLayout';
import { MfaEnrolment } from './MfaEnrolment';
import { useSession, useSignOut } from './session';

/** Platform administrators cannot go further without two-step verification. */
export function SetupMfaPage() {
  const { t } = useTranslation();
  const required = useSession().mfa_setup_required;
  // The session refreshes on focus once codes are issued; stay here until they are saved.
  const [neededAtStart] = useState(required);
  const [finished, setFinished] = useState(false);
  const signOut = useSignOut();
  if (!neededAtStart || (finished && !required)) return <Navigate to="/" replace />;
  return (
    <AuthLayout title={t('mfa.requiredTitle')} intro={t('mfa.requiredIntro')}>
      <MfaEnrolment onFinished={() => { setFinished(true); void refreshSession(); }} />
      <Button variant="ghost" className="mt-6 -ml-4" onClick={() => signOut.mutate()}>{t('app.signOut')}</Button>
    </AuthLayout>
  );
}
