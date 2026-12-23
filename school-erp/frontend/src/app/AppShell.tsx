import { Check, ChevronsUpDown, CircleUserRound, Eye, Lock, LogOut, Menu, UserRound, WifiOff, X } from 'lucide-react';
import { Dialog, DropdownMenu } from 'radix-ui';
import { Suspense, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { Link, NavLink, Outlet, useNavigate } from 'react-router-dom';
import { useCan, useSession, useSignOut, useSwitchSchool } from '@/features/auth/session';
import { useOnline } from '@/shared/lib/browser';
import { cn } from '@/shared/lib/cn';
import { formatDateTime } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Loading } from '@/shared/ui/states';
import { Notice } from '@/shared/ui/surface';
import { platformNav, schoolNav, setupNav } from './nav';
import { Preferences } from './Preferences';

const menuPanel = 'z-50 min-w-56 max-w-[calc(100vw-2rem)] rounded-lg border border-line bg-surface p-1 text-ink shadow-lg';
const menuItem = 'flex min-h-11 cursor-pointer items-center gap-3 rounded-md px-3 py-2 outline-none data-highlighted:bg-raised [&_svg]:size-4';

export function AppShell() {
  const { t } = useTranslation();
  const me = useSession();
  const [open, setOpen] = useState(false);
  return (
    <div className="min-h-dvh lg:grid lg:grid-cols-[16rem_1fr]">
      <a href="#content" className="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:rounded-lg focus:bg-surface focus:px-4 focus:py-3">{t('app.skip')}</a>
      <aside className="on-board sticky top-0 hidden h-dvh overflow-y-auto bg-board text-chalk lg:block"><Sidebar /></aside>
      <div className="flex min-w-0 flex-col">
        <header className="sticky top-0 z-30 flex h-16 items-center gap-1 border-b border-line bg-surface px-2 sm:px-6">
          <Dialog.Root open={open} onOpenChange={setOpen}>
            <Dialog.Trigger asChild><Button variant="ghost" size="icon" className="lg:hidden" aria-label={t('app.openMenu')}><Menu aria-hidden /></Button></Dialog.Trigger>
            <Dialog.Portal>
              <Dialog.Overlay className="fixed inset-0 z-40 bg-black/50" />
              <Dialog.Content aria-describedby={undefined} className="on-board fixed inset-y-0 left-0 z-50 w-72 max-w-[85vw] overflow-y-auto bg-board text-chalk">
                <Dialog.Title className="sr-only">{t('app.menu')}</Dialog.Title>
                <Dialog.Close className="absolute top-2.5 right-2 grid size-11 place-items-center rounded-lg hover:bg-board-raised" aria-label={t('common.close')}><X aria-hidden /></Dialog.Close>
                <Sidebar onNavigate={() => setOpen(false)} />
              </Dialog.Content>
            </Dialog.Portal>
          </Dialog.Root>
          <SchoolSwitcher />
          <div className="ml-auto flex items-center">
            <div className="hidden sm:block"><Preferences /></div>
            <AccountMenu />
          </div>
        </header>
        <Banners />
        {/* A new school means new screens: nothing typed or loaded for the last one survives. */}
        <main id="content" tabIndex={-1} key={`${me.active_school?.school.id}`} className="mx-auto w-full max-w-6xl flex-1 px-4 py-6 outline-none sm:px-6 sm:py-8">
          <Suspense fallback={<Loading />}><Outlet /></Suspense>
        </main>
      </div>
    </div>
  );
}

function Sidebar({ onNavigate }: { onNavigate?: () => void }) {
  const { t } = useTranslation();
  const me = useSession();
  const can = useCan();
  const active = me.active_school?.usable ? me.active_school : null;
  const groups = [
    { label: 'nav.schoolGroup' as const, items: active ? schoolNav : [] },
    { label: 'nav.setupGroup' as const, items: active ? setupNav : [] },
    { label: 'nav.platformGroup' as const, items: me.is_platform_admin ? platformNav : [] },
  ].map(({ label, items }) => ({ label, visible: items.filter((item) => !item.permission || can(item.permission)) })).filter(({ visible }) => visible.length > 0);
  return (
    <div className="flex min-h-full flex-col">
      <Link to="/" onClick={onNavigate} className="flex h-16 items-center gap-3 px-4 pr-14 lg:pr-4">
        {active ? <Crest /> : <img src="/favicon.svg" alt="" width={36} height={36} className="rounded-lg" />}
        <span className="line-clamp-2 leading-tight font-semibold">{active ? active.school.name : t('app.name')}</span>
      </Link>
      {groups.map(({ label, visible }) => (
          <nav key={label} aria-label={t(label)} className="px-2 pt-3">
            {groups.length > 1 && <p className="px-3 pb-1 text-sm text-chalk-muted">{t(label)}</p>}
            <ul className="space-y-0.5">
              {visible.map(({ to, label: text, icon: Icon, end }) => (
                <li key={to}>
                  <NavLink to={to} end={end} onClick={onNavigate} className={({ isActive }) => cn(
                    'relative flex min-h-11 items-center gap-3 rounded-lg px-3 hover:bg-board-raised',
                    isActive && 'bg-board-raised font-semibold before:absolute before:inset-y-2 before:left-0 before:w-1 before:rounded-full before:bg-marigold')}>
                    <Icon className="size-5 shrink-0" strokeWidth={1.75} aria-hidden />{t(text)}
                  </NavLink>
                </li>
              ))}
            </ul>
          </nav>
      ))}
      <div className="mt-auto p-4 sm:hidden [&_button]:text-chalk [&_button]:hover:bg-board-raised"><Preferences /></div>
    </div>
  );
}

/** The school's own logo, or its initials in its own colour. */
export function Crest({ size = 36 }: { size?: number }) {
  const { school } = useSession().active_school!;
  if (school.has_logo) {
    return <img src={`/api/v1/school/logo?school_id=${school.id}&v=${school.logo_version}`} alt="" width={size} height={size} className="shrink-0 rounded-lg bg-white object-contain" style={{ width: size, height: size }} />;
  }
  return (
    <span aria-hidden style={{ width: size, height: size, borderColor: school.primary_color ?? undefined }}
      className="grid shrink-0 place-items-center rounded-lg border-2 border-marigold bg-white text-sm font-bold text-[#17211d]">
      {school.name.split(/\s+/).slice(0, 2).map((word) => word[0]).join('')}
    </span>
  );
}

function SchoolSwitcher() {
  const { t } = useTranslation();
  const { schools, active_school: active } = useSession();
  const navigate = useNavigate();
  const switchSchool = useSwitchSchool(() => void navigate('/dashboard'));
  const current = active?.school.name ?? t('app.platform');
  if (schools.length < 2) return <p className="truncate px-2 font-medium lg:hidden">{current}</p>;
  return (
    <DropdownMenu.Root>
      <DropdownMenu.Trigger asChild>
        <Button variant="ghost" busy={switchSchool.isPending} className="min-w-0 shrink px-2" aria-label={t('app.switchSchool', { school: current })}>
          <span className="truncate">{current}</span><ChevronsUpDown aria-hidden />
        </Button>
      </DropdownMenu.Trigger>
      <DropdownMenu.Portal>
        <DropdownMenu.Content align="start" sideOffset={6} className={menuPanel}>
          <DropdownMenu.Label className="px-3 py-1.5 text-sm text-muted">{t('app.yourSchools')}</DropdownMenu.Label>
          <DropdownMenu.RadioGroup value={String(active?.school.id ?? '')}>
            {schools.map((school) => (
              <DropdownMenu.RadioItem key={school.id} value={String(school.id)} disabled={school.status === 'suspended'} className={cn(menuItem, 'data-disabled:cursor-not-allowed data-disabled:text-muted')}
                onSelect={() => { if (school.id !== active?.school.id) switchSchool.mutate(school.id); }}>
                <span className="flex-1">{school.name}</span>
                {school.status === 'suspended' && <span className="text-sm">{t('status.suspended')}</span>}
                <DropdownMenu.ItemIndicator><Check aria-hidden /></DropdownMenu.ItemIndicator>
              </DropdownMenu.RadioItem>
            ))}
          </DropdownMenu.RadioGroup>
        </DropdownMenu.Content>
      </DropdownMenu.Portal>
    </DropdownMenu.Root>
  );
}

function AccountMenu() {
  const { t } = useTranslation();
  const me = useSession();
  const signOut = useSignOut();
  return (
    <DropdownMenu.Root>
      <DropdownMenu.Trigger asChild>
        <Button variant="ghost" className="px-3" aria-label={t('app.accountMenu', { name: me.user.name })}>
          <CircleUserRound className="!size-5" aria-hidden /><span className="hidden max-w-40 truncate md:inline">{me.user.name}</span>
        </Button>
      </DropdownMenu.Trigger>
      <DropdownMenu.Portal>
        <DropdownMenu.Content align="end" sideOffset={6} className={menuPanel}>
          <div className="px-3 py-2">
            <p className="font-medium">{me.user.name}</p>
            <p className="text-sm break-all text-muted">{me.user.email}</p>
            {me.active_school && me.active_school.roles.length > 0 && <p className="text-sm text-muted">{me.active_school.roles.map((role) => role.name).join(', ')}</p>}
          </div>
          <DropdownMenu.Separator className="my-1 h-px bg-line" />
          <DropdownMenu.Item asChild className={menuItem}><Link to="/account"><UserRound aria-hidden />{t('app.account')}</Link></DropdownMenu.Item>
          <DropdownMenu.Item className={menuItem} onSelect={() => signOut.mutate()}><LogOut aria-hidden />{t('app.signOut')}</DropdownMenu.Item>
        </DropdownMenu.Content>
      </DropdownMenu.Portal>
    </DropdownMenu.Root>
  );
}

function Banners() {
  const { t } = useTranslation();
  const { active_school: active } = useSession();
  const online = useOnline();
  return (
    <div role="status">
      {!online && <Notice icon={WifiOff} tone="slate" className="rounded-none sm:px-6">{t('app.offline')}</Notice>}
      {active?.support_expires_at && (
        <Notice icon={Eye} tone="amber" className="rounded-none sm:px-6" action={<Link className="font-semibold underline" to="/platform/support-access">{t('app.supportManage')}</Link>}>
          {t('app.supportBanner', { school: active.school.name, time: formatDateTime(active.support_expires_at) })}
        </Notice>
      )}
      {active?.usable && !active.support_expires_at && !active.writable && <Notice icon={Lock} tone="red" className="rounded-none sm:px-6">{t('app.readOnly')}</Notice>}
      {active?.writable && active.subscription_status === 'past_due' && <Notice icon={Lock} tone="amber" className="rounded-none sm:px-6">{t('app.pastDue')}</Notice>}
    </div>
  );
}
