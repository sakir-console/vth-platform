import type { ApplicationFields, InstituteProfile } from '@/api/institutes';
import locations from '@/content/bd-locations.json';

/** Division keys and their district keys, shared with the API (resources/js/content/bd-locations.json). */
export const DIVISIONS = locations.divisions as Record<string, string[]>;

export function districtsOf(division: string | null): string[] {
    return division === null ? [] : (DIVISIONS[division] ?? []);
}

/** The English name when the interface is English and one was given; otherwise the name as registered. */
export function localizedName(locale: string, name: string | null, nameEn: string | null): string {
    return locale === 'en' && nameEn ? nameEn : (name ?? nameEn ?? '');
}

export function profileFields(profile: InstituteProfile): ApplicationFields {
    return {
        institute_name: profile.name,
        institute_name_en: profile.name_en,
        has_eiin: profile.eiin !== null,
        eiin: profile.eiin,
        institute_type: profile.type,
        address_line: profile.address.address_line,
        division: profile.address.division,
        district: profile.address.district,
        upazila: profile.address.upazila,
        union_name: profile.address.union_name,
        contact_phone: profile.contact.phone,
        contact_email: profile.contact.email,
        head_name: profile.head.name,
        head_designation: profile.head.designation,
    };
}
