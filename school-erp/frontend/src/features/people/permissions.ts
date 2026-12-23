import i18n from '@/shared/i18n';

/** "leave.view_all" is filed under "leave__view_all", because a dot separates levels in the language files. */
export function permissionLabel(permission: string): string {
  const key = `permissions.${permission.replaceAll('.', '__')}`;
  return i18n.exists(key) ? i18n.t(key as 'permissions.school__view') : permission;
}
