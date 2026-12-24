export interface BrandingSlot {
    id: number;
    width: number;
    height: number;
    size: number;
    updated_at: string | null;
}

export interface BrandingProps {
    can_manage: boolean;
    /** Null when the user may not manage settings. Keys use underscores (reports_primary_head_name). */
    settings: Record<string, string> | null;
    setting_labels: Record<string, string>;
    /** Branding kind -> the stored image, or null when none is uploaded. */
    slots: Record<string, BrandingSlot | null>;
    own_signature: BrandingSlot | null;
    templates: { key: string; name: string; version: number }[];
}
