<?php
/** What Airavata lets people call who are not full administrators, from its KeyCloakSecurityManager (AIRAVATA 0.21). */

const USER_CALLS = [
    'addUserComputeResourcePreference', 'addUserStoragePreference', 'cloneExperiment', 'createExperiment', 'createGroupResourceProfile',
    'createProject', 'deleteApplicationDeployment', 'deleteExperiment', 'deletePWDCredential', 'deleteProject', 'deleteSSHPubKey',
    'deleteUserComputeResourcePreference', 'deleteUserResourceProfile', 'deleteUserStoragePreference', 'doesUserHaveSSHAccount',
    'fetchIntermediateOutputs', 'generateAndRegisterSSHKeys', 'getAPIVersion', 'getAccessibleAppModules', 'getAccessibleApplicationDeployments',
    'getAllAccessibleGroups', 'getAllAccessibleUsers', 'getAllAppModules', 'getAllApplicationDeployments', 'getAllApplicationInterfaceNames',
    'getAllApplicationInterfaces', 'getAllComputeResourceNames', 'getAllCredentialSummaries', 'getAllCredentialSummaryForUsersInGateway',
    'getAllDirectlyAccessibleGroups', 'getAllDirectlyAccessibleUsers', 'getAllNotifications', 'getAllUserComputeResourcePreferences',
    'getAllUserStoragePreferences', 'getApplicationDeployment', 'getApplicationDeploymentsForAppModuleAndGroupResourceProfile',
    'getApplicationInputs', 'getApplicationInterface', 'getApplicationModule', 'getApplicationOutputs', 'getAvailableAppInterfaceComputeResources',
    'getBatchQueueResourcePolicy', 'getChildDataProducts', 'getComputeResource', 'getCredentialSummary', 'getDataProduct',
    'getDetailedExperimentTree', 'getExperiment', 'getExperimentOutputs', 'getExperimentStatus', 'getExperimentsInProject', 'getGatewayGroups',
    'getGatewayResourceProfile', 'getGroupBatchQueueResourcePolicyList', 'getGroupComputeResourcePolicy', 'getGroupComputeResourcePolicyList',
    'getGroupComputeResourcePrefList', 'getGroupComputeResourcePreference', 'getGroupResourceList', 'getGroupResourceProfile',
    'getIntermediateOutputProcessStatus', 'getIntermediateOutputs', 'getJobDetails', 'getJobStatuses', 'getNotification', 'getParentDataProduct',
    'getProject', 'getSSHAccountProvisioners', 'getUserComputeResourcePreference', 'getUserExperiments', 'getUserProjects', 'getUserResourceProfile',
    'getUserStoragePreference', 'getWorkflow', 'getWorkflowTemplateId', 'isUserResourceProfileExists', 'isWorkflowExistWithName', 'launchExperiment',
    'registerApplicationDeployment', 'registerDataProduct', 'registerPwdCredential', 'registerReplicaLocation', 'registerUserResourceProfile',
    'removeGroupBatchQueueResourcePolicy', 'removeGroupComputePrefs', 'removeGroupComputeResourcePolicy', 'removeGroupResourceProfile',
    'revokeSharingOfResourceFromGroups', 'revokeSharingOfResourceFromUsers', 'searchExperiments', 'searchExperimentsByApplication',
    'searchExperimentsByCreationTime', 'searchExperimentsByDesc', 'searchExperimentsByName', 'searchExperimentsByStatus',
    'searchProjectsByProjectDesc', 'searchProjectsByProjectName', 'setupUserComputeResourcePreferencesForSSH', 'shareResourceWithGroups',
    'shareResourceWithUsers', 'terminateExperiment', 'updateApplicationDeployment', 'updateExperiment', 'updateExperimentConfiguration',
    'updateGroupResourceProfile', 'updateProject', 'updateResourceScheduleing', 'updateUserComputeResourcePreference', 'updateUserResourceProfile',
    'updateUserStoragePreference', 'userHasAccess', 'validateExperiment',
];

const READ_ONLY_ADMINISTRATOR_CALLS = [
    ...USER_CALLS,
    'cloneExperimentByAdmin', 'deleteResourceJobManager', 'getAllCredentialSummaryForGateway', 'getAllGatewayComputeResourcePreferences',
    'getAllGatewayPWDCredentials', 'getAllGatewayResourceProfiles', 'getAllGatewaySSHPubKeys', 'getAllGatewayStoragePreferences',
    'getAllStorageResourceNames', 'getAllUserResourceProfiles', 'getAppModuleDeployedResources', 'getExperimentByAdmin', 'getExperimentStatistics',
    'getGateway', 'getGatewayComputeResourcePreference', 'getGatewayStoragePreference', 'getGridFTPDataMovement', 'getResourceJobManager',
    'getSCPDataMovement', 'getSSHPubKey', 'getStorageResource', 'getUnicoreDataMovement',
];
