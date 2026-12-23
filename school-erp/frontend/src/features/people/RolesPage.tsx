import { Plus } from 'lucide-react';
import { useTranslation } from 'react-i18next';
import { Link } from 'react-router-dom';
import { useCanChange } from '@/features/auth/session';
import { useData } from '@/shared/api/hooks';
import type { Role } from '@/shared/api/types';
import { formatNumber } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Page } from '@/shared/ui/page';
import { Loaded } from '@/shared/ui/states';
import { Badge } from '@/shared/ui/surface';
import { DataTable } from '@/shared/ui/table';

export function RolesPage() {
  const { t } = useTranslation();
  const query = useData<Role[]>('/roles');
  return (
    <Page title={t('nav.roles')} purpose={t('roles.purpose')} action={useCanChange()('role.manage') && <Button asChild><Link to="/roles/new"><Plus aria-hidden />{t('roles.create')}</Link></Button>}>
      <Loaded query={query} rows={8}>
        {(roles) => <DataTable caption={t('nav.roles')} rows={roles} columns={[
          { key: 'name', header: t('roles.role'), cell: (role) => <Link to={`/roles/${role.id}`} className="inline-flex min-h-11 items-center text-primary underline underline-offset-4 md:min-h-0">{role.name}</Link> },
          { key: 'kind', header: t('roles.kind'), cell: (role) => <Badge tone={role.is_system ? 'neutral' : 'green'}>{t(role.is_system ? 'roles.standard' : 'roles.custom')}</Badge> },
          { key: 'permissions', header: t('roles.permissions'), align: 'right', cell: (role) => formatNumber(role.permissions?.length ?? 0) },
          { key: 'members', header: t('roles.members'), align: 'right', cell: (role) => formatNumber(role.members_count ?? 0) },
        ]} />}
      </Loaded>
    </Page>
  );
}
