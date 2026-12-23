import { useTranslation } from 'react-i18next';
import { Badge, type Tone } from '@/shared/ui/surface';
import type { Step } from './types';

const tones: Record<Step, Tone> = { draft: 'slate', submitted: 'amber', verified: 'amber', assessed: 'amber', approved: 'green', enrolled: 'green', rejected: 'red', withdrawn: 'slate' };

export function StepPill({ step }: { step: Step }) {
  const { t } = useTranslation();
  return <Badge tone={tones[step]}>{t(`applications.steps.${step}`)}</Badge>;
}
