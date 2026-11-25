import type { LucideIcon } from '@lucide/vue';
import {
    Briefcase,
    Building2,
    FileText,
    Hash,
    Image,
    Inbox,
    ListTree,
    Mail,
    MailOpen,
    Megaphone,
    MessageSquare,
    Newspaper,
    PartyPopper,
    Presentation,
    Search,
    ShoppingBag,
    Tag,
    Target,
    UserRoundSearch,
    Video,
} from '@lucide/vue';

/**
 * Lucide icons a template may use (templates store the icon *name*, HLD C2).
 * Keeps the bundle small: only these icons are included. The admin icon picker
 * (A10) offers exactly this list; unknown names fall back to FileText.
 */
export const templateIcons: Record<string, LucideIcon> = {
    Briefcase,
    Building2,
    FileText,
    Hash,
    Image,
    Inbox,
    ListTree,
    Mail,
    MailOpen,
    Megaphone,
    MessageSquare,
    Newspaper,
    PartyPopper,
    Presentation,
    Search,
    ShoppingBag,
    Tag,
    Target,
    UserRoundSearch,
    Video,
};

export function templateIcon(name: string): LucideIcon {
    return templateIcons[name] ?? FileText;
}
