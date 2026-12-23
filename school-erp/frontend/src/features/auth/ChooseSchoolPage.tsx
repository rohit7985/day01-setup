import { useTranslation } from 'react-i18next';
import { Navigate, useNavigate } from 'react-router-dom';
import { homeOf } from '@/app/guards';
import { Button } from '@/shared/ui/button';
import { Message } from '@/shared/ui/states';
import { AuthLayout } from './AuthLayout';
import { useSession, useSignOut, useSwitchSchool } from './session';

export function ChooseSchoolPage() {
  const { t } = useTranslation();
  const me = useSession();
  const navigate = useNavigate();
  const signOut = useSignOut();
  const switchSchool = useSwitchSchool(() => void navigate('/dashboard'));
  if (homeOf(me) !== '/choose-school') return <Navigate to={homeOf(me)} replace />;
  const open = me.schools.filter((school) => school.status !== 'suspended');
  const suspended = me.schools.filter((school) => school.status === 'suspended');
  return (
    <AuthLayout title={t('choose.title')} intro={open.length > 0 ? t('choose.intro') : undefined}>
      {open.length === 0 && <Message title={t(suspended.length > 0 ? 'choose.suspendedTitle' : 'choose.noneTitle')}>
        {suspended.length > 0 ? t('choose.suspended', { schools: suspended.map((school) => school.name).join(', ') }) : t('choose.none')}
      </Message>}
      <ul className="space-y-3">
        {open.map((school) => (
          <li key={school.id}><Button variant="secondary" className="w-full justify-start py-3 text-left" busy={switchSchool.isPending && switchSchool.variables === school.id} onClick={() => switchSchool.mutate(school.id)}>{school.name}</Button></li>
        ))}
      </ul>
      <Button variant="ghost" className="mt-6 -ml-4" onClick={() => signOut.mutate()}>{t('app.signOut')}</Button>
    </AuthLayout>
  );
}
