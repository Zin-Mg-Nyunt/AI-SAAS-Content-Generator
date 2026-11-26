import type { CustomTone, SystemToneSummary } from '../catalog';

/** Custom tone field limits (HLD U4; sample length is a Part E starting value from config). */
export type ToneLimits = {
    /** Max custom tones per user (confirmed business rule: 20). */
    maxTones: number;
    nameMax: number;
    sampleMin: number;
    sampleMax: number;
    descriptionMax: number;
};

/** Props for `user/Tones` (HLD U4): served by ToneController in Stage D. */
export type TonesPageProps = {
    systemTones: SystemToneSummary[];
    /** The signed-in user's tones, most recently updated first. Never visible to admins. */
    customTones: CustomTone[];
    limits: ToneLimits;
};
