import { useTranslation } from 'react-i18next';
import { Badge, type Tone } from './surface';

// One colour per state across the whole app (UI_UX_GUIDELINES section 4).
const toneOf = {
  onboarding: 'amber', active: 'green', suspended: 'red', trial: 'amber', past_due: 'red', expired: 'red',
  inactive: 'slate', pending: 'amber', accepted: 'green', revoked: 'slate', open: 'amber', resolved: 'green', closed: 'slate',
  draft: 'amber', current: 'green',
  transferred: 'slate', withdrawn: 'slate', graduated: 'green', converted: 'green', approved: 'green', rejected: 'red',
} as const satisfies Record<string, Tone>;

export type Status = keyof typeof toneOf;

export function StatusPill({ status }: { status: Status }) {
  const { t } = useTranslation();
  return <Badge tone={toneOf[status]}>{t(`status.${status}`)}</Badge>;
}
