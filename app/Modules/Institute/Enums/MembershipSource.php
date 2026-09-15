<?php

namespace App\Modules\Institute\Enums;

/**
 * How a membership was first created (institute_memberships.source).
 * Later role grants on the same membership do not change it.
 */
enum MembershipSource: string
{
    case InstituteApplication = 'institute_application';
    case InstructorApplication = 'instructor_application';
    case StudentApplication = 'student_application';
    case InstituteAdmin = 'institute_admin';
}
