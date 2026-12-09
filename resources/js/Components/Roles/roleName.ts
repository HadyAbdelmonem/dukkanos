// Role display name (2026-12-09): template roles show their Arabic
// (or English) template name — المالك / المدير / الكاشير / المحاسب /
// أمين المخزن — via lang roles.templates, whatever name is stored
// in the database. Custom roles show the name as entered.
export interface RoleNameLike {
    name: string;
    template: string;
    is_template: boolean;
}

export function roleDisplayName(
    role: RoleNameLike,
    t: (key: string) => string,
): string {
    return role.is_template ? t(`roles.templates.${role.template}`) : role.name;
}
