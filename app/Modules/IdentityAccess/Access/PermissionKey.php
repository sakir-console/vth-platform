<?php

namespace App\Modules\IdentityAccess\Access;

use App\Modules\IdentityAccess\Enums\AccessScope;

/**
 * Permissions checked by Laravel gates, policies and institute context.
 * The database catalog (roles, permissions, role_permissions) mirrors these
 * values; AccessCatalogTest keeps them equal.
 */
enum PermissionKey: string
{
    case PlatformApplicationsView = 'platform.institute_applications.view';
    case PlatformApplicationsRequestInformation = 'platform.institute_applications.request_information';
    case PlatformApplicationsDecide = 'platform.institute_applications.decide';
    case PlatformApplicationDocumentsView = 'platform.institute_application_documents.view';
    case PlatformInstitutesView = 'platform.institutes.view';
    case InstituteProfileView = 'institute.profile.view';
    case InstituteMembershipsView = 'institute.memberships.view';
    case InstituteApplicationHistoryView = 'institute.application_history.view';
    case InstituteSetupComplete = 'institute.setup.complete';
    case InstituteInstructorApplicationsView = 'institute.instructor_applications.view';
    case InstituteInstructorApplicationsRequestInformation = 'institute.instructor_applications.request_information';
    case InstituteInstructorApplicationsDecide = 'institute.instructor_applications.decide';
    case InstituteInstructorAccountsCreate = 'institute.instructor_accounts.create';
    case InstituteInstructorCredentialsReissue = 'institute.instructor_credentials.reissue';
    case InstituteInstructorWorkspaceView = 'institute.instructor_workspace.view';

    public function scope(): AccessScope
    {
        return str_starts_with($this->value, 'platform.') ? AccessScope::Platform : AccessScope::Institute;
    }
}
