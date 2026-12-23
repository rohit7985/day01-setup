import { useQueryClient } from '@tanstack/react-query';
import { UserPlus } from 'lucide-react';
import { Tabs } from 'radix-ui';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';
import { toast } from 'sonner';
import { z } from 'zod';
import { useCanChange, useSession } from '@/features/auth/session';
import { phone } from '@/features/school/profileFields';
import { api } from '@/shared/api/client';
import { useAction, useData, useList, useListState } from '@/shared/api/hooks';
import type { Invitation, Member, RoleRef } from '@/shared/api/types';
import { formatDate, formatDateTime } from '@/shared/lib/format';
import { Button } from '@/shared/ui/button';
import { Confirm, Modal } from '@/shared/ui/dialog';
import { CheckGroup, Form, SubmitButton, TextField, useSchemaForm } from '@/shared/ui/form';
import { Page } from '@/shared/ui/page';
import { Loaded } from '@/shared/ui/states';
import { StatusPill } from '@/shared/ui/status';
import { FilterSelect, ListView, SearchBox } from '@/shared/ui/table';

const tab = 'min-h-11 border-b-2 border-transparent px-4 font-medium text-muted hover:text-ink data-[state=active]:border-primary data-[state=active]:text-ink';

export function PeoplePage() {
  const { t } = useTranslation();
  const manage = useCanChange()('member.manage');
  const state = useListState();
  const [inviting, setInviting] = useState(false);
  const current = state.get('tab') === 'invitations' ? 'invitations' : 'members';
  return (
    <Page title={t('nav.people')} purpose={t('people.purpose')} action={manage && <Button onClick={() => setInviting(true)}><UserPlus aria-hidden />{t('people.invite')}</Button>}>
      <Tabs.Root value={current} onValueChange={(value) => state.set({ tab: value === 'members' ? '' : value, q: '', status: '', role: '' })}>
        <Tabs.List aria-label={t('nav.people')} className="mb-5 flex border-b border-line">
          <Tabs.Trigger value="members" className={tab}>{t('people.members')}</Tabs.Trigger>
          <Tabs.Trigger value="invitations" className={tab}>{t('people.invitations')}</Tabs.Trigger>
        </Tabs.List>
        <Tabs.Content value="members" className="outline-none"><Members manage={manage} /></Tabs.Content>
        <Tabs.Content value="invitations" className="outline-none"><Invitations manage={manage} /></Tabs.Content>
      </Tabs.Root>
      <Modal open={inviting} onOpenChange={setInviting} title={t('people.invite')} description={t('people.inviteHint')}><InviteForm onDone={() => { setInviting(false); state.set({ tab: 'invitations' }); }} /></Modal>
    </Page>
  );
}

function Members({ manage }: { manage: boolean }) {
  const { t } = useTranslation();
  const { user } = useSession();
  const state = useListState(['status']);
  const query = useList<Member>('/members', state.params);
  const [editing, setEditing] = useState<Member | null>(null);
  const status = useAction(({ member, to }: { member: Member; to: Member['status'] }) => api.put(`/members/${member.id}/status`, { status: to }), { success: t('people.statusSaved'), refresh: ['/members', '/dashboard'] });
  return (
    <>
      <ListView caption={t('people.members')} query={query} state={state} empty={{ title: t('people.empty'), text: t('people.inviteHint') }}
        filters={<><SearchBox state={state} label={t('people.search')} /><FilterSelect state={state} name="status" label={t('fields.status')} all={t('common.all')} options={[['active', t('status.active')], ['suspended', t('status.suspended')]]} /></>}
        columns={[
          { key: 'name', header: t('fields.name'), cell: (member) => <>{member.name}<span className="block text-sm font-normal break-all text-muted">{member.email}</span></> },
          { key: 'roles', header: t('people.roles'), cell: (member) => member.roles?.map((role) => role.name).join(', ') || '—' },
          { key: 'status', header: t('fields.status'), cell: (member) => <StatusPill status={member.status} /> },
          { key: 'login', header: t('people.lastLogin'), cell: (member) => (member.last_login_at ? formatDateTime(member.last_login_at) : t('people.never')) },
          ...(manage ? [{
            key: 'actions', header: t('fields.actions'), align: 'right' as const,
            // Nobody changes their own access; the server refuses it too.
            cell: (member: Member) => member.user_id === user.id ? <span className="text-sm text-muted">{t('people.you')}</span> : (
              <span className="inline-flex flex-wrap justify-end gap-2">
                <Button variant="secondary" size="sm" aria-label={t('people.changeRolesNamed', { name: member.name })} onClick={() => setEditing(member)}>{t('people.changeRoles')}</Button>
                {member.status === 'active' ? (
                  <Confirm trigger={<Button variant="secondary" size="sm" aria-label={t('people.suspendNamed', { name: member.name })}>{t('people.suspend')}</Button>}
                    title={t('people.suspendTitle', { name: member.name })} action={t('people.suspend')} onConfirm={() => status.mutateAsync({ member, to: 'suspended' })}>{t('people.suspendText')}</Confirm>
                ) : <Button variant="secondary" size="sm" aria-label={t('people.restoreNamed', { name: member.name })} onClick={() => status.mutate({ member, to: 'active' })}>{t('people.restore')}</Button>}
              </span>
            ),
          }] : []),
        ]} />
      <Modal open={editing !== null} onOpenChange={() => setEditing(null)} title={t('people.changeRolesNamed', { name: editing?.name ?? '' })}>{editing && <RolesForm member={editing} onDone={() => setEditing(null)} />}</Modal>
    </>
  );
}

function Invitations({ manage }: { manage: boolean }) {
  const { t } = useTranslation();
  const state = useListState();
  const query = useList<Invitation>('/invitations', state.params);
  const resend = useAction((invitation: Invitation) => api.post(`/invitations/${invitation.id}/resend`), { success: t('people.resent'), refresh: ['/invitations', '/dashboard'] });
  const revoke = useAction((invitation: Invitation) => api.delete(`/invitations/${invitation.id}`), { success: t('people.revoked'), refresh: ['/invitations', '/dashboard'] });
  return (
    <ListView caption={t('people.invitations')} query={query} state={state} empty={{ title: t('people.noInvitations'), text: t('people.inviteHint') }}
      columns={[
        { key: 'name', header: t('fields.name'), cell: (invitation) => <>{invitation.name}<span className="block text-sm font-normal break-all text-muted">{invitation.email}</span></> },
        { key: 'state', header: t('fields.status'), cell: (invitation) => <StatusPill status={invitation.state} /> },
        { key: 'expires', header: t('people.expires'), cell: (invitation) => formatDate(invitation.expires_at) },
        ...(manage ? [{
          key: 'actions', header: t('fields.actions'), align: 'right' as const,
          cell: (invitation: Invitation) => ['pending', 'expired'].includes(invitation.state) && (
            <span className="inline-flex flex-wrap justify-end gap-2">
              <Button variant="secondary" size="sm" busy={resend.isPending && resend.variables?.id === invitation.id} aria-label={t('people.resendNamed', { name: invitation.name })} onClick={() => resend.mutate(invitation)}>{t('people.resend')}</Button>
              <Confirm trigger={<Button variant="secondary" size="sm" aria-label={t('people.revokeNamed', { name: invitation.name })}>{t('people.revoke')}</Button>}
                title={t('people.revokeTitle', { name: invitation.name })} action={t('people.revoke')} onConfirm={() => revoke.mutateAsync(invitation)}>{t('people.revokeText')}</Confirm>
            </span>
          ),
        }] : []),
      ]} />
  );
}

const roleIds = z.array(z.string()).min(1).transform((ids) => ids.map(Number));

function RolePicker({ held = [] }: { held?: RoleRef[] }) {
  const { t } = useTranslation();
  const query = useData<RoleRef[]>('/roles/assignable');
  return (
    <Loaded query={query}>
      {(roles) => {
        // A role this person may not hand out still shows if it is already held, so saving does not silently drop it.
        const all = [...roles, ...held.filter((role) => !roles.some(({ id }) => id === role.id))];
        return <CheckGroup name="role_ids" label={t('people.roles')} hint={t('people.rolesHint')} options={all.map((role) => [role.id, role.name])} />;
      }}
    </Loaded>
  );
}

const inviteSchema = z.object({ name: z.string().trim().min(1).max(125), email: z.email().max(190), phone, role_ids: roleIds });

function InviteForm({ onDone }: { onDone: () => void }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const form = useSchemaForm(inviteSchema, { name: '', email: '', phone: '', role_ids: [] });
  return (
    <Form form={form} onSubmit={async (values) => {
      await api.post('/invitations', values);
      await Promise.all(['/invitations', '/dashboard'].map((path) => client.invalidateQueries({ queryKey: [path] })));
      toast.success(t('people.invited', { email: values.email }));
      onDone();
    }}>
      <TextField name="name" label={t('fields.fullName')} autoComplete="off" />
      <TextField name="email" type="email" label={t('fields.email')} autoComplete="off" autoCapitalize="none" />
      <TextField name="phone" type="tel" label={t('fields.phone')} autoComplete="off" optional />
      <RolePicker />
      <SubmitButton>{t('people.sendInvite')}</SubmitButton>
    </Form>
  );
}

const rolesSchema = z.object({ role_ids: roleIds });

function RolesForm({ member, onDone }: { member: Member; onDone: () => void }) {
  const { t } = useTranslation();
  const client = useQueryClient();
  const form = useSchemaForm(rolesSchema, { role_ids: (member.roles ?? []).map((role) => String(role.id)) });
  return (
    <Form form={form} onSubmit={async (values) => {
      await api.put(`/members/${member.id}/roles`, values);
      await Promise.all(['/members', '/roles'].map((path) => client.invalidateQueries({ queryKey: [path] })));
      toast.success(t('people.rolesSaved', { name: member.name }));
      onDone();
    }}>
      <RolePicker held={member.roles} />
      <SubmitButton>{t('people.saveRoles')}</SubmitButton>
    </Form>
  );
}
