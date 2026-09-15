import type { DirectoryInstitute, InstructorApplicationDraft, InstructorApplicationInput } from '@/api/instructors';

type Translate = (key: string, values?: Record<string, unknown>) => string;

export function emptyInstructorDraft(): InstructorApplicationDraft {
    return { institute: null, designation: '', applicant_message: '', declaration: false };
}

/** Checks the browser can make before calling the API; the server validates everything again. */
export function instructorDraftErrors(draft: InstructorApplicationDraft, t: Translate): Record<string, string> {
    const errors: Record<string, string> = {};

    if (draft.institute === null) {
        errors.requested_institute_id = t('instructors.directory.required');
    }

    if (!draft.declaration) {
        errors.declaration_accepted = t('instructors.form.declarationRequired');
    }

    return errors;
}

export function instructorDraftPayload(draft: InstructorApplicationDraft): InstructorApplicationInput {
    return {
        requested_institute_id: draft.institute?.id ?? '',
        designation: draft.designation.trim() || null,
        applicant_message: draft.applicant_message.trim() || null,
        declaration_accepted: draft.declaration,
    };
}

export function instituteLocation(institute: Pick<DirectoryInstitute, 'district' | 'upazila'>, t: Translate): string {
    const district = t(`panel.locations.districts.${institute.district}`);

    return institute.upazila ? `${institute.upazila}, ${district}` : district;
}
