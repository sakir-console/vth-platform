<?php

namespace App\Modules\Institute\Enums;

enum GuardianLinkOrigin: string
{
    /** A guardian asked to be linked to an existing student username. */
    case GuardianRequest = 'guardian_request';

    /** Created verified when the guardian's enrolment application was approved. */
    case StudentApplication = 'student_application';

    /** Added by an Institute Admin (new guardian account, or an invitation). */
    case InstituteAdmin = 'institute_admin';
}
