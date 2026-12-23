import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { Button } from '@/shared/ui/button';
import { Page } from '@/shared/ui/page';
import { Message } from '@/shared/ui/states';

export function NotFound() {
  const { t } = useTranslation();
  return <Page title={t('errors.notFoundTitle')} purpose={t('errors.notFoundHint')}><Button asChild><Link to="/">{t('errors.goHome')}</Link></Button></Page>;
}

export function Crashed() {
  const { t } = useTranslation();
  return <main><Message role="alert" title={t('errors.crashTitle')} action={<Button onClick={() => location.reload()}>{t('errors.reload')}</Button>}>{t('errors.crashHint')}</Message></main>;
}
