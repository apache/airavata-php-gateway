<?php
/** In-memory data behind the fake Airavata. Method names follow the Thrift API; profile services are prefixed. */

use Airavata\API\Error\ExperimentNotFoundException;
use Airavata\API\Error\InvalidRequestException;
use Airavata\Model\AppCatalog\AccountProvisioning\SSHAccountProvisioner;
use Airavata\Model\AppCatalog\AppDeployment\ApplicationDeploymentDescription;
use Airavata\Model\AppCatalog\AppDeployment\ApplicationModule;
use Airavata\Model\AppCatalog\AppDeployment\CommandObject;
use Airavata\Model\AppCatalog\AppDeployment\SetEnvPaths;
use Airavata\Model\AppCatalog\AppInterface\ApplicationInterfaceDescription;
use Airavata\Model\AppCatalog\ComputeResource\BatchQueue;
use Airavata\Model\AppCatalog\ComputeResource\ComputeResourceDescription;
use Airavata\Model\AppCatalog\ComputeResource\JobSubmissionInterface;
use Airavata\Model\AppCatalog\ComputeResource\ResourceJobManager;
use Airavata\Model\AppCatalog\ComputeResource\SSHJobSubmission;
use Airavata\Model\AppCatalog\GatewayGroups\GatewayGroups;
use Airavata\Model\AppCatalog\GatewayProfile\ComputeResourcePreference;
use Airavata\Model\AppCatalog\GatewayProfile\GatewayResourceProfile;
use Airavata\Model\AppCatalog\GatewayProfile\StoragePreference;
use Airavata\Model\AppCatalog\StorageResource\StorageResourceDescription;
use Airavata\Model\AppCatalog\UserResourceProfile\UserComputeResourcePreference;
use Airavata\Model\AppCatalog\UserResourceProfile\UserResourceProfile;
use Airavata\Model\AppCatalog\UserResourceProfile\UserStoragePreference;
use Airavata\Model\Application\Io\InputDataObjectType;
use Airavata\Model\Application\Io\OutputDataObjectType;
use Airavata\Model\Credential\Store\CredentialSummary;
use Airavata\Model\Data\Movement\DataMovementInterface;
use Airavata\Model\Data\Movement\SCPDataMovement;
use Airavata\Model\Data\Replica\DataProductModel;
use Airavata\Model\Data\Replica\DataReplicaLocationModel;
use Airavata\Model\Experiment\ExperimentModel;
use Airavata\Model\Experiment\ExperimentStatistics;
use Airavata\Model\Experiment\ExperimentSummaryModel;
use Airavata\Model\Experiment\UserConfigurationDataModel;
use Airavata\Model\Group\GroupModel;
use Airavata\Model\Job\JobModel;
use Airavata\Model\Process\ProcessModel;
use Airavata\Model\Scheduling\ComputationalResourceSchedulingModel;
use Airavata\Model\Status\ExperimentState;
use Airavata\Model\Status\ExperimentStatus;
use Airavata\Model\Status\JobStatus;
use Airavata\Model\Status\ProcessStatus;
use Airavata\Model\Status\TaskStatus;
use Airavata\Model\Task\TaskModel;
use Airavata\Model\User\UserProfile;
use Airavata\Model\Workspace\Gateway;
use Airavata\Model\Workspace\Notification;
use Airavata\Model\Workspace\Project;

class FakeGateway
{
    const EPOCH_MS = 1500000000000;
    const UUID = '00000000-0000-4000-8000-00000000000';
    const GATEWAY_ID = 'test';
    const DATA_ROOT = '/var/www/experimentData';

    private $projects = [];
    private $experiments = [];
    private $modules = [];
    private $interfaces = [];
    private $deployments = [];
    private $computeResources = [];
    private $storageResources = [];
    private $gatewayProfiles = [];
    private $userResourceProfiles = [];
    private $userProfiles = [];
    private $credentials = [];
    private $notifications = [];
    private $gateways = [];
    private $dataProducts = [];
    private $sharing = [];
    private $created = 0;

    public function __construct()
    {
        $this->modules['mod-echo'] = new ApplicationModule(['appModuleId' => 'mod-echo', 'appModuleName' => 'Echo', 'appModuleVersion' => '1.0', 'appModuleDescription' => 'Echoes its input']);
        $this->modules['mod-gauss'] = new ApplicationModule(['appModuleId' => 'mod-gauss', 'appModuleName' => 'Gaussian', 'appModuleVersion' => '09', 'appModuleDescription' => "Gaussian's <09>"]);

        $this->interfaces['app-echo'] = new ApplicationInterfaceDescription([
            'applicationInterfaceId' => 'app-echo', 'applicationName' => 'Echo', 'applicationDescription' => 'Echo interface',
            'applicationModules' => ['mod-echo'], 'archiveWorkingDirectory' => false, 'hasOptionalFileInputs' => true,
            'applicationInputs' => [
                $this->input('Input File', 3, null, 2),
                $this->input('Message.Text', 0, 'hello', 1),
                $this->input('Mode', 0, 'fast,slow', 3),
                $this->input('Count', 1, '5', 4),
                $this->input('Scale', 2, '0.5', 5),
            ],
            'applicationOutputs' => [
                new OutputDataObjectType(['name' => 'Echoed', 'value' => '', 'type' => 0]),
                new OutputDataObjectType(['name' => 'Echo-STDOUT', 'value' => 'stdout.txt', 'type' => 5]),
            ],
        ]);
        $this->interfaces['app-gauss'] = new ApplicationInterfaceDescription([
            'applicationInterfaceId' => 'app-gauss', 'applicationName' => 'Gaussian', 'applicationDescription' => 'Gaussian interface',
            'applicationModules' => ['mod-gauss'], 'archiveWorkingDirectory' => true, 'hasOptionalFileInputs' => false,
            'applicationInputs' => [$this->input('Main Input', 0, 'x', 1)],
            'applicationOutputs' => [new OutputDataObjectType(['name' => 'Log', 'value' => '*.log', 'type' => 3])],
        ]);

        foreach (['1' => 'hpc.example.org', '2' => 'cloud.example.org'] as $number => $hostName) {
            $this->computeResources["cr-$number"] = new ComputeResourceDescription([
                'computeResourceId' => "cr-$number", 'hostName' => $hostName, 'hostAliases' => ["alias$number"], 'ipAddresses' => ["192.0.2.$number"],
                'resourceDescription' => "Cluster $number", 'enabled' => true, 'maxMemoryPerNode' => 128, 'fileSystems' => [0 => '/home', 3 => '/scratch'],
                'batchQueues' => [
                    $this->queue('normal', 48, 10, 256, true),
                    $this->queue('long', 10000, 100, 5000, false),
                ],
                'jobSubmissionInterfaces' => [new JobSubmissionInterface(['jobSubmissionInterfaceId' => "jsi-$number", 'jobSubmissionProtocol' => 1, 'priorityOrder' => 0])],
                'dataMovementInterfaces' => [new DataMovementInterface(['dataMovementInterfaceId' => "dmi-$number", 'dataMovementProtocol' => 1, 'priorityOrder' => 0])],
            ]);
        }
        foreach (['1' => 'storage.example.org', '2' => 'archive.example.org'] as $number => $hostName) {
            $this->storageResources["sr-$number"] = new StorageResourceDescription([
                'storageResourceId' => "sr-$number", 'hostName' => $hostName, 'storageResourceDescription' => "Storage $number", 'enabled' => true,
                'dataMovementInterfaces' => [new DataMovementInterface(['dataMovementInterfaceId' => "sdmi-$number", 'dataMovementProtocol' => 1, 'priorityOrder' => 0])],
                'creationTime' => self::EPOCH_MS, 'updateTime' => self::EPOCH_MS,
            ]);
        }

        foreach (['dep-echo' => 'mod-echo', 'dep-gauss' => 'mod-gauss'] as $id => $moduleId) {
            $this->deployments[$id] = new ApplicationDeploymentDescription([
                'appDeploymentId' => $id, 'appModuleId' => $moduleId, 'computeHostId' => 'cr-1', 'executablePath' => '/opt/run.sh', 'parallelism' => 0,
                'appDeploymentDescription' => 'Deployment on cluster 1', 'defaultQueueName' => 'normal', 'defaultNodeCount' => 2, 'defaultCPUCount' => 32,
                'moduleLoadCmds' => [new CommandObject(['command' => 'module load x', 'commandOrder' => 0])],
                'libPrependPaths' => [new SetEnvPaths(['name' => 'LD_LIBRARY_PATH', 'value' => '/lib/a'])],
                'libAppendPaths' => [], 'setEnvironment' => [new SetEnvPaths(['name' => 'MODE', 'value' => 'x', 'envPathOrder' => 0])],
                'preJobCommands' => [new CommandObject(['command' => 'date', 'commandOrder' => 0])], 'postJobCommands' => [],
            ]);
        }

        $this->gatewayProfiles[self::GATEWAY_ID] = new GatewayResourceProfile([
            'gatewayID' => self::GATEWAY_ID, 'credentialStoreToken' => 'ssh-1', 'identityServerTenant' => 'tenant', 'identityServerPwdCredToken' => 'pwd-1',
            'computeResourcePreferences' => [
                $this->computePreference('cr-1', null),
                $this->computePreference('cr-2', 'TestProvisioner'),
            ],
            'storagePreferences' => [new StoragePreference(['storageResourceId' => 'sr-1', 'loginUserName' => 'pga', 'fileSystemRootLocation' => self::DATA_ROOT])],
        ]);

        foreach (['admin1', 'user1'] as $username) {
            $this->userResourceProfiles[$username] = new UserResourceProfile([
                'userId' => $username, 'gatewayID' => self::GATEWAY_ID, 'credentialStoreToken' => 'ssh-1',
                'userComputeResourcePreferences' => [new UserComputeResourcePreference([
                    'computeResourceId' => 'cr-1', 'loginUserName' => $username, 'preferredBatchQueue' => 'normal', 'scratchLocation' => '/scratch',
                    'allocationProjectNumber' => 'A-1', 'validated' => true, 'reservationStartTime' => self::EPOCH_MS, 'reservationEndTime' => self::EPOCH_MS,
                ])],
                'userStoragePreferences' => [new UserStoragePreference(['storageResourceId' => 'sr-1', 'loginUserName' => $username, 'fileSystemRootLocation' => '/data'])],
            ]);
        }

        $this->credentials = [
            'ssh-1' => $this->credential(0, 'ssh-1', 'Default SSH Key'),
            'ssh-2' => $this->credential(0, 'ssh-2', 'Spare <key>'),
            'pwd-1' => $this->credential(1, 'pwd-1', 'Identity password'),
        ];

        foreach (['p1' => ['user1', 'Default Project'], 'p2' => ['user1', "Kim's <Project>"], 'p3' => ['user2', 'Shared Project'], 'p4' => ['admin1', 'Admin Project']] as $key => [$owner, $name]) {
            $id = "project{$key}_" . self::UUID . $key[1];
            $this->projects[$id] = new Project(['projectID' => $id, 'owner' => $owner, 'gatewayId' => self::GATEWAY_ID, 'name' => $name, 'description' => "Description of $name", 'creationTime' => self::EPOCH_MS]);
            $this->sharing[$id] = [2 => [$owner], 0 => [$owner], 1 => [$owner, 'user1', 'user2']];
        }

        $this->dataProducts['airavata-dp://input'] = $this->dataProduct('airavata-dp://input', 'in put.txt');
        $this->dataProducts['airavata-dp://missing'] = $this->dataProduct('airavata-dp://missing', 'gone.txt');
        $this->addExperiment('exp1', 'user1', 'Finished run', ExperimentState::COMPLETED);
        $this->addExperiment('exp2', 'user1', 'Draft <run>', ExperimentState::CREATED);
        $this->addExperiment('exp3', 'user1', 'Failed run', ExperimentState::FAILED);
        $this->addExperiment('exp4', 'user1', 'Running run', ExperimentState::EXECUTING);
        $this->addExperiment('exp5', 'user2', 'Other gateway', ExperimentState::COMPLETED, 'elsewhere');

        foreach (['1' => 0, '2' => 1, '3' => 2] as $number => $priority) {
            $this->notifications["notice-$number"] = new Notification([
                'notificationId' => "notice-$number", 'gatewayId' => self::GATEWAY_ID, 'title' => "Notice $number", 'notificationMessage' => "Message $number",
                'creationTime' => self::EPOCH_MS, 'publishedTime' => self::EPOCH_MS, 'expirationTime' => $number === 3 ? self::EPOCH_MS : 4000000000000, 'priority' => $priority,
            ]);
        }

        foreach ([1 => ['test', 1], 2 => ['requested', 0], 3 => ['created', 6], 4 => ['denied', 5], 5 => ['deployed', 7]] as $number => [$id, $status]) {
            $this->gateways["internal-$number"] = new Gateway([
                'airavataInternalGatewayId' => "internal-$number", 'gatewayId' => $id, 'gatewayApprovalStatus' => $status, 'gatewayName' => ucfirst($id) . ' Gateway',
                'domain' => "$id.example.org", 'emailAddress' => "$id@example.org", 'gatewayAcronym' => $id, 'gatewayURL' => "https://$id.example.org",
                'gatewayPublicAbstract' => 'Public abstract', 'reviewProposalDescription' => 'Proposal', 'gatewayAdminFirstName' => 'Ada', 'gatewayAdminLastName' => 'Admin',
                'gatewayAdminEmail' => "admin@$id.example.org", 'identityServerUserName' => 'gwadmin', 'identityServerPasswordToken' => 'pwd-1', 'declinedReason' => 'None',
                'oauthClientId' => 'client', 'oauthClientSecret' => 'client-secret', 'requestCreationTime' => self::EPOCH_MS + $number, 'requesterUsername' => $number === 2 ? 'nobody' : 'provider1',
            ]);
        }
    }

    private function input($name, $type, $value, $order)
    {
        return new InputDataObjectType(['name' => $name, 'value' => $value, 'type' => $type, 'applicationArgument' => '', 'standardInput' => false, 'userFriendlyDescription' => "Describe $name",
            'metaData' => '', 'inputOrder' => $order, 'isRequired' => true, 'requiredToAddedToCommandLine' => true, 'dataStaged' => false, 'isReadOnly' => false]);
    }

    private function queue($name, $runTime, $nodes, $processors, $isDefault)
    {
        return new BatchQueue(['queueName' => $name, 'queueDescription' => "$name queue", 'maxRunTime' => $runTime, 'maxNodes' => $nodes, 'maxProcessors' => $processors, 'maxJobsInQueue' => 50,
            'maxMemory' => 64000, 'cpuPerNode' => 16, 'defaultNodeCount' => 1, 'defaultCPUCount' => 16, 'defaultWalltime' => 30, 'queueSpecificMacros' => '', 'isDefaultQueue' => $isDefault]);
    }

    private function computePreference($computeResourceId, $provisioner)
    {
        return new ComputeResourcePreference(['computeResourceId' => $computeResourceId, 'overridebyAiravata' => true, 'loginUserName' => 'gateway', 'preferredJobSubmissionProtocol' => 1,
            'preferredDataMovementProtocol' => 1, 'preferredBatchQueue' => 'normal', 'scratchLocation' => '/scratch', 'allocationProjectNumber' => 'A-1', 'usageReportingGatewayId' => '',
            'qualityOfService' => '', 'reservation' => '', 'reservationStartTime' => self::EPOCH_MS, 'reservationEndTime' => self::EPOCH_MS,
            'sshAccountProvisioner' => $provisioner, 'sshAccountProvisionerAdditionalInfo' => $provisioner ? 'Ask the help desk' : null]);
    }

    private function credential($type, $token, $description)
    {
        return new CredentialSummary(['type' => $type, 'gatewayId' => self::GATEWAY_ID, 'username' => 'user1', 'publicKey' => "ssh-rsa AAAA $token \n", 'persistedTime' => self::EPOCH_MS, 'token' => $token, 'description' => $description]);
    }

    private function dataProduct($uri, $fileName)
    {
        return new DataProductModel(['productUri' => $uri, 'gatewayId' => self::GATEWAY_ID, 'productName' => $fileName, 'ownerName' => 'user1', 'dataProductType' => 0, 'replicaLocations' => [
            new DataReplicaLocationModel(['replicaId' => "$uri-replica", 'replicaName' => $fileName, 'replicaLocationCategory' => 0, 'replicaPersistentType' => 0, 'storageResourceId' => 'sr-1',
                'filePath' => 'file://web:' . self::DATA_ROOT . "/user1/projectp1/run/$fileName"]),
        ]]);
    }

    private function addExperiment($key, $owner, $name, $state, $gatewayId = self::GATEWAY_ID)
    {
        $id = "{$key}_" . self::UUID . substr($key, -1);
        $inputs = [$this->input('Input File', 3, 'airavata-dp://input', 2), $this->input('Message.Text', 0, 'hi', 1), $this->input('Extra', 4, 'airavata-dp://input,airavata-dp://missing', 3)];
        $outputs = [
            new OutputDataObjectType(['name' => 'Echoed', 'value' => 'parsed-out: 42', 'type' => 0]),
            new OutputDataObjectType(['name' => 'Result', 'value' => 'airavata-dp://input', 'type' => 3]),
            new OutputDataObjectType(['name' => 'Lost', 'value' => 'airavata-dp://missing', 'type' => 5]),
            new OutputDataObjectType(['name' => 'Many', 'value' => 'airavata-dp://input,airavata-dp://missing', 'type' => 4]),
        ];
        $scheduling = new ComputationalResourceSchedulingModel(['resourceHostId' => 'cr-1', 'totalCPUCount' => 16, 'nodeCount' => 1, 'numberOfThreads' => 0, 'queueName' => 'normal', 'wallTimeLimit' => 30, 'totalPhysicalMemory' => 0]);
        $task = fn ($taskId, $type) => new TaskModel(['taskId' => $taskId, 'taskType' => $type, 'parentProcessId' => "process-$key", 'creationTime' => self::EPOCH_MS, 'lastUpdateTime' => self::EPOCH_MS,
            'taskStatuses' => [new TaskStatus(['state' => 2, 'timeOfStateChange' => self::EPOCH_MS, 'reason' => 'done', 'statusId' => "$taskId-status"])], 'taskErrors' => [], 'jobs' => []]);
        $this->experiments[$id] = new ExperimentModel([
            'experimentId' => $id, 'projectId' => 'projectp1_' . self::UUID . '1', 'gatewayId' => $gatewayId, 'experimentType' => 0, 'userName' => $owner, 'experimentName' => $name,
            'creationTime' => self::EPOCH_MS, 'description' => "About $name", 'executionId' => 'app-echo', 'enableEmailNotification' => true, 'emailAddresses' => ["$owner@example.org"],
            'userConfigurationData' => new UserConfigurationDataModel(['airavataAutoSchedule' => false, 'overrideManualScheduledParams' => false, 'computationalResourceScheduling' => $scheduling,
                'storageId' => 'sr-1', 'experimentDataDir' => self::DATA_ROOT . '/user1/projectp1/run/', 'useUserCRPref' => false]),
            'experimentInputs' => $inputs, 'experimentOutputs' => $outputs,
            'experimentStatus' => [new ExperimentStatus(['state' => $state, 'timeOfStateChange' => self::EPOCH_MS + 60000, 'reason' => 'seed', 'statusId' => "$key-status"])],
            'errors' => [],
            'processes' => [new ProcessModel(['processId' => "process-$key", 'experimentId' => $id, 'creationTime' => self::EPOCH_MS, 'lastUpdateTime' => self::EPOCH_MS,
                'processStatuses' => [new ProcessStatus(['state' => 10, 'timeOfStateChange' => self::EPOCH_MS, 'reason' => 'done', 'processId' => "process-$key", 'statusId' => 's'])],
                'applicationInterfaceId' => 'app-echo', 'applicationDeploymentId' => 'dep-echo', 'computeResourceId' => 'cr-1',
                'processInputs' => [$this->input('Input File', 3, 'file://web:' . self::DATA_ROOT . '/user1/projectp1/run/in put.txt', 2), $this->input('Message.Text', 0, 'hi', 1)],
                'processOutputs' => [new OutputDataObjectType(['name' => 'Echoed', 'value' => 'parsed-out: 42', 'type' => 0])],
                'processResourceSchedule' => $scheduling, 'tasks' => [$task('task-b', 3), $task('task-a', 0)], 'taskDag' => 'task-a,task-b', 'processErrors' => [],
                'experimentDataDir' => self::DATA_ROOT . '/user1/projectp1/run/', 'userName' => $owner])],
        ]);
        $this->sharing[$id] = [2 => [$owner], 0 => [$owner], 1 => [$owner, 'user2']];
    }

    private function newId($prefix)
    {
        return "{$prefix}_" . self::UUID . (++$this->created);
    }

    private function user($call)
    {
        return $call->authzToken->claimsMap['userName'];
    }

    private function summary($experiment)
    {
        $status = end($experiment->experimentStatus);
        return new ExperimentSummaryModel(['experimentId' => $experiment->experimentId, 'projectId' => $experiment->projectId, 'gatewayId' => $experiment->gatewayId, 'creationTime' => $experiment->creationTime,
            'userName' => $experiment->userName, 'name' => $experiment->experimentName, 'description' => $experiment->description, 'executionId' => $experiment->executionId, 'resourceHostId' => 'cr-1',
            'experimentStatus' => ExperimentState::$__names[$status->state], 'statusUpdateTime' => $status->timeOfStateChange]);
    }

    private function setState($experimentId, $state)
    {
        $this->experiments[$experimentId]->experimentStatus[] = new ExperimentStatus(['state' => $state, 'timeOfStateChange' => self::EPOCH_MS + 120000, 'reason' => 'test', 'statusId' => 'later']);
    }

    public function getAPIVersion()
    {
        return '0.21-SNAPSHOT';
    }

    public function getGatewayGroups()
    {
        return new GatewayGroups(['gatewayId' => self::GATEWAY_ID, 'adminsGroupId' => 'admins', 'readOnlyAdminsGroupId' => 'readers', 'defaultGatewayUsersGroupId' => 'users']);
    }

    // Projects

    public function getProject($call)
    {
        if (!isset($this->projects[$call->projectId])) {
            throw new InvalidRequestException(['message' => "No project {$call->projectId}"]);
        }
        return $this->projects[$call->projectId];
    }

    public function getUserProjects($call)
    {
        return array_values(array_filter($this->projects, fn ($project) => $project->owner === $call->userName || $project->name === 'Shared Project' && $call->userName === 'user1'));
    }

    public function createProject($call)
    {
        $call->project->projectID = $this->newId('project');
        $call->project->creationTime = self::EPOCH_MS;
        $this->projects[$call->project->projectID] = $call->project;
        $this->sharing[$call->project->projectID] = [2 => [$call->project->owner], 0 => [], 1 => []];
        return $call->project->projectID;
    }

    public function updateProject($call)
    {
        if ($call->updatedProject->name === 'reject') {
            throw new InvalidRequestException(['message' => 'Rejected by the fake']);
        }
        $call->updatedProject->projectID = $call->projectId;
        $this->projects[$call->projectId] = $call->updatedProject;
    }

    // Experiments

    public function getExperiment($call)
    {
        if (!isset($this->experiments[$call->airavataExperimentId])) {
            throw new ExperimentNotFoundException(['message' => "No experiment {$call->airavataExperimentId}"]);
        }
        return $this->experiments[$call->airavataExperimentId];
    }

    public function getExperimentByAdmin($call)
    {
        return $this->getExperiment($call);
    }

    public function getDetailedExperimentTree($call)
    {
        return $this->getExperiment($call);
    }

    public function getExperimentsInProject($call)
    {
        return array_values(array_filter($this->experiments, fn ($experiment) => $experiment->projectId === $call->projectId));
    }

    public function searchExperiments($call)
    {
        $summaries = array_filter(array_map([$this, 'summary'], array_values($this->experiments)), fn ($summary) => $summary->userName === $call->userName
            && (!isset($call->filters[0]) || stripos($summary->name, $call->filters[0]) !== false)
            && (!in_array($summary->experimentStatus, ExperimentState::$__names) || !array_diff(array_intersect($call->filters, ExperimentState::$__names), [$summary->experimentStatus])));
        return array_slice(array_values($summaries), $call->offset, $call->limit);
    }

    public function createExperiment($call)
    {
        if ($call->experiment->experimentName === 'reject') {
            throw new InvalidRequestException(['message' => 'Rejected by the fake']);
        }
        $id = $this->newId('experiment');
        $call->experiment->experimentId = $id;
        $call->experiment->creationTime = self::EPOCH_MS;
        $this->experiments[$id] = $call->experiment;
        $this->sharing[$id] = [2 => [$call->experiment->userName], 0 => [], 1 => []];
        $this->setState($id, ExperimentState::CREATED);
        return $id;
    }

    public function updateExperiment($call)
    {
        $this->experiments[$call->airavataExperimentId] = $call->experiment;
    }

    public function cloneExperiment($call)
    {
        $source = $this->experiments[$call->existingExperimentID];
        $clone = clone $source;
        $clone->experimentId = $this->newId('clone');
        $clone->experimentName = $call->newExperimentName;
        $clone->projectId = $call->newExperimentProjectId ?: $source->projectId;
        $clone->experimentStatus = [];
        $this->experiments[$clone->experimentId] = $clone;
        $this->sharing[$clone->experimentId] = [2 => [$this->user($call)], 0 => [], 1 => []];
        $this->setState($clone->experimentId, ExperimentState::CREATED);
        return $clone->experimentId;
    }

    public function cloneExperimentByAdmin($call)
    {
        return $this->cloneExperiment($call);
    }

    public function launchExperiment($call)
    {
        if ($call->airavataExperimentId === 'exp3_' . self::UUID . '3') {
            throw new InvalidRequestException(['message' => 'Not launchable']);
        }
        $this->setState($call->airavataExperimentId, ExperimentState::LAUNCHED);
    }

    public function terminateExperiment($call)
    {
        $this->setState($call->airavataExperimentId, ExperimentState::CANCELING);
    }

    private function job()
    {
        return new JobModel(['jobId' => '1234', 'taskId' => 'task-b', 'processId' => 'process-exp1', 'jobDescription' => "#!/bin/sh\necho", 'creationTime' => self::EPOCH_MS, 'jobName' => 'A1234', 'workingDir' => '/scratch/x',
            'jobStatuses' => [new JobStatus(['jobState' => 3, 'timeOfStateChange' => self::EPOCH_MS, 'reason' => 'done', 'statusId' => 'j'])], 'exitCode' => 0]);
    }

    public function getJobDetails($call)
    {
        return $call->airavataExperimentId === 'exp1_' . self::UUID . '1' ? [$this->job()] : [];
    }

    public function getJobStatuses($call)
    {
        return $this->getJobDetails($call) ? ['1234' => $this->job()->jobStatuses[0]] : [];
    }

    public function getExperimentStatistics()
    {
        $byState = [];
        foreach ($this->experiments as $experiment) {
            $byState[end($experiment->experimentStatus)->state][] = $this->summary($experiment);
        }
        $of = fn (...$states) => array_merge([], ...array_map(fn ($state) => $byState[$state] ?? [], $states));
        $groups = ['completed' => $of(7), 'cancelled' => $of(5, 6), 'failed' => $of(8), 'created' => $of(0, 1), 'running' => $of(2, 3, 4)];
        $statistics = new ExperimentStatistics(['allExperimentCount' => count($this->experiments), 'allExperiments' => array_merge(...array_values($groups))]);
        foreach ($groups as $name => $experiments) {
            $statistics->{"{$name}ExperimentCount"} = count($experiments);
            $statistics->{"{$name}Experiments"} = $experiments;
        }
        return $statistics;
    }

    // Data products

    public function registerDataProduct($call)
    {
        $uri = 'airavata-dp://' . $this->newId('upload');
        $call->dataProductModel->productUri = $uri;
        $this->dataProducts[$uri] = $call->dataProductModel;
        return $uri;
    }

    public function getDataProduct($call)
    {
        return $this->dataProducts[$call->dataProductUri] ?? throw new InvalidRequestException(['message' => 'No data product']);
    }

    // Application catalog

    public function getAllAppModules()
    {
        return array_values($this->modules);
    }

    public function registerApplicationModule($call)
    {
        $id = $call->applicationModule->appModuleId = $this->newId('module');
        $this->modules[$id] = $call->applicationModule;
        return $id;
    }

    public function updateApplicationModule($call)
    {
        $call->applicationModule->appModuleId = $call->appModuleId;
        $this->modules[$call->appModuleId] = $call->applicationModule;
        return true;
    }

    public function deleteApplicationModule($call)
    {
        unset($this->modules[$call->appModuleId]);
        return true;
    }

    public function getAllApplicationInterfaces()
    {
        return array_values($this->interfaces);
    }

    public function getAllApplicationInterfaceNames()
    {
        return array_map(fn ($interface) => $interface->applicationName, $this->interfaces);
    }

    public function getApplicationInterface($call)
    {
        return $this->interfaces[$call->appInterfaceId] ?? throw new InvalidRequestException(['message' => 'No interface']);
    }

    public function getApplicationInputs($call)
    {
        return $this->interfaces[$call->appInterfaceId]->applicationInputs;
    }

    public function getApplicationOutputs($call)
    {
        return $this->interfaces[$call->appInterfaceId]->applicationOutputs;
    }

    public function registerApplicationInterface($call)
    {
        $id = $call->applicationInterface->applicationInterfaceId = $this->newId('interface');
        $this->interfaces[$id] = $call->applicationInterface;
        return $id;
    }

    public function cloneApplicationInterface($call)
    {
        $clone = clone $this->interfaces[$call->existingAppInterfaceID];
        $clone->applicationInterfaceId = $this->newId('interface');
        $clone->applicationName = $call->newApplicationName;
        $this->interfaces[$clone->applicationInterfaceId] = $clone;
        return $clone->applicationInterfaceId;
    }

    public function updateApplicationInterface($call)
    {
        $call->applicationInterface->applicationInterfaceId = $call->appInterfaceId;
        $this->interfaces[$call->appInterfaceId] = $call->applicationInterface;
        return true;
    }

    public function deleteApplicationInterface($call)
    {
        unset($this->interfaces[$call->appInterfaceId]);
        return true;
    }

    public function getAllApplicationDeployments()
    {
        return array_values($this->deployments);
    }

    public function registerApplicationDeployment($call)
    {
        $id = $call->applicationDeployment->appDeploymentId = $this->newId('deployment');
        $this->deployments[$id] = $call->applicationDeployment;
        return $id;
    }

    public function updateApplicationDeployment($call)
    {
        $call->applicationDeployment->appDeploymentId = $call->appDeploymentId;
        $this->deployments[$call->appDeploymentId] = $call->applicationDeployment;
        return true;
    }

    public function deleteApplicationDeployment($call)
    {
        unset($this->deployments[$call->appDeploymentId]);
        return true;
    }

    public function getAvailableAppInterfaceComputeResources()
    {
        return ['cr-1' => 'hpc.example.org'];
    }

    // Compute and storage resources

    public function getAllComputeResourceNames()
    {
        return array_map(fn ($resource) => $resource->hostName, $this->computeResources);
    }

    public function getComputeResource($call)
    {
        return $this->computeResources[$call->computeResourceId] ?? throw new InvalidRequestException(['message' => 'No compute resource']);
    }

    public function registerComputeResource($call)
    {
        $id = $call->computeResourceDescription->computeResourceId = $this->newId('compute');
        $this->computeResources[$id] = $call->computeResourceDescription;
        return $id;
    }

    public function updateComputeResource($call)
    {
        $this->computeResources[$call->computeResourceId] = $call->computeResourceDescription;
        return true;
    }

    public function deleteComputeResource($call)
    {
        unset($this->computeResources[$call->computeResourceId]);
        return true;
    }

    public function getSSHJobSubmission($call)
    {
        return new SSHJobSubmission(['jobSubmissionInterfaceId' => $call->jobSubmissionId, 'securityProtocol' => 1, 'alternativeSSHHostName' => 'login.example.org', 'sshPort' => 22, 'monitorMode' => 2,
            'resourceJobManager' => new ResourceJobManager(['resourceJobManagerId' => 'rjm-1', 'resourceJobManagerType' => 2, 'pushMonitoringEndpoint' => '', 'jobManagerBinPath' => '/usr/bin',
                'jobManagerCommands' => [0 => 'sbatch', 2 => 'scancel'], 'parallelismPrefix' => [1 => 'mpirun']])]);
    }

    public function getSCPDataMovement($call)
    {
        return new SCPDataMovement(['dataMovementInterfaceId' => $call->dataMovementId, 'securityProtocol' => 1, 'alternativeSCPHostName' => 'scp.example.org', 'sshPort' => 22]);
    }

    public function getAllStorageResourceNames()
    {
        return array_map(fn ($resource) => $resource->hostName, $this->storageResources);
    }

    public function getStorageResource($call)
    {
        return $this->storageResources[$call->storageResourceId];
    }

    public function registerStorageResource($call)
    {
        $id = $call->storageResourceDescription->storageResourceId = $this->newId('storage');
        $this->storageResources[$id] = $call->storageResourceDescription;
        return $id;
    }

    public function updateStorageResource($call)
    {
        $this->storageResources[$call->storageResourceId] = $call->storageResourceDescription;
        return true;
    }

    public function deleteStorageResource($call)
    {
        unset($this->storageResources[$call->storageResourceId]);
        return true;
    }

    // Gateway and user resource profiles

    public function getGateway()
    {
        return $this->gateways['internal-1'];
    }

    public function getGatewayResourceProfile($call)
    {
        return $this->gatewayProfiles[$call->gatewayID];
    }

    public function getAllGatewayResourceProfiles()
    {
        return array_values($this->gatewayProfiles);
    }

    public function updateGatewayResourceProfile($call)
    {
        $this->gatewayProfiles[$call->gatewayID] = $call->gatewayResourceProfile;
        return true;
    }

    public function getSSHAccountProvisioners()
    {
        return [new SSHAccountProvisioner(['name' => 'TestProvisioner', 'canCreateAccount' => false, 'canInstallSSHKey' => true, 'configParams' => []])];
    }

    public function doesUserHaveSSHAccount($call)
    {
        return $call->userId === 'user2';
    }

    public function setupUserComputeResourcePreferencesForSSH($call)
    {
        return new UserComputeResourcePreference(['computeResourceId' => $call->computeResourceId, 'loginUserName' => $call->userId, 'scratchLocation' => '/scratch', 'validated' => true]);
    }

    public function isUserResourceProfileExists($call)
    {
        return isset($this->userResourceProfiles[$call->userId]);
    }

    public function getUserResourceProfile($call)
    {
        return $this->userResourceProfiles[$call->userId];
    }

    public function registerUserResourceProfile($call)
    {
        $profile = $call->userResourceProfile;
        $profile->userComputeResourcePreferences ??= [];
        $profile->userStoragePreferences ??= [];
        $this->userResourceProfiles[$profile->userId] = $profile;
        return $profile->userId;
    }

    public function updateUserResourceProfile($call)
    {
        $this->userResourceProfiles[$call->userId] = $call->userResourceProfile;
        return true;
    }

    public function addUserComputeResourcePreference($call)
    {
        $this->userResourceProfiles[$call->userId]->userComputeResourcePreferences[] = $call->userComputeResourcePreference;
        return true;
    }

    public function updateUserComputeResourcePreference($call)
    {
        $this->deleteUserComputeResourcePreference($call);
        return $this->addUserComputeResourcePreference($call);
    }

    public function deleteUserComputeResourcePreference($call)
    {
        $profile = $this->userResourceProfiles[$call->userId];
        $profile->userComputeResourcePreferences = array_values(array_filter($profile->userComputeResourcePreferences,
            fn ($preference) => $preference->computeResourceId !== ($call->userComputeResourceId)));
        return true;
    }

    public function addUserStoragePreference($call)
    {
        $this->userResourceProfiles[$call->userId]->userStoragePreferences[] = $call->userStoragePreference;
        return true;
    }

    // Credentials

    public function getAllCredentialSummaries($call)
    {
        return array_values(array_filter($this->credentials, fn ($credential) => $credential->type === $call->type));
    }

    public function generateAndRegisterSSHKeys($call)
    {
        $token = $this->newId('ssh');
        $this->credentials[$token] = $this->credential(0, $token, $call->description);
        return $token;
    }

    public function registerPwdCredential($call)
    {
        $token = $this->newId('pwd');
        $this->credentials[$token] = $this->credential(1, $token, $call->description);
        return $token;
    }

    public function deleteSSHPubKey($call)
    {
        unset($this->credentials[$call->airavataCredStoreToken]);
        return true;
    }

    public function deletePWDCredential($call)
    {
        return $this->deleteSSHPubKey($call);
    }

    // Notices

    public function getAllNotifications()
    {
        return array_values($this->notifications);
    }

    public function getNotification($call)
    {
        return $this->notifications[$call->notificationId];
    }

    public function createNotification($call)
    {
        $id = $call->notification->notificationId = $this->newId('notice');
        $this->notifications[$id] = $call->notification;
        return $id;
    }

    public function updateNotification($call)
    {
        $this->notifications[$call->notification->notificationId] = $call->notification;
        return true;
    }

    public function deleteNotification($call)
    {
        unset($this->notifications[$call->notificationId]);
        return true;
    }

    // Sharing

    public function userHasAccess($call)
    {
        $user = $this->user($call);
        $shared = $this->sharing[$call->resourceId] ?? [];
        return in_array($user, $shared[2] ?? []) || in_array($user, $shared[$call->permissionType] ?? []);
    }

    public function getAllAccessibleUsers($call)
    {
        return array_map(fn ($user) => "$user@" . self::GATEWAY_ID, $this->sharing[$call->resourceId][$call->permissionType] ?? []);
    }

    public function getAllUsersInGateway()
    {
        return array_keys(accounts());
    }

    public function shareResourceWithUsers($call)
    {
        foreach ($call->userPermissionList as $user => $permission) {
            $this->sharing[$call->resourceId][$permission][] = strtok($user, '@');
        }
        return true;
    }

    // Profile services

    public function groupManagerServiceGetAllGroupsUserBelongs($call)
    {
        return array_map(fn ($id) => new GroupModel(['id' => $id, 'name' => $id, 'ownerId' => 'admin1', 'members' => [], 'admins' => []]), $this->groupsOf(strtok($call->userName, '@')));
    }

    public function groupsOf(string $userName): array
    {
        $groups = ['admin1' => ['admins', 'users'], 'reader1' => ['readers'], 'pending1' => [], 'provider1' => [], 'firstlogin1' => []];
        return $groups[$userName] ?? ['users'];
    }

    public function userProfileServiceGetUserProfileById($call)
    {
        $account = accounts()[$call->userId];
        return $this->userProfiles[$call->userId] ??= new UserProfile(['userModelVersion' => '1', 'airavataInternalUserId' => "$call->userId@test", 'userId' => $call->userId, 'gatewayId' => self::GATEWAY_ID,
            'emails' => [$account['email']], 'firstName' => $account['firstName'], 'lastName' => $account['lastName'], 'homeOrganization' => 'Test Org', 'creationTime' => self::EPOCH_MS,
            'lastAccessTime' => self::EPOCH_MS, 'validUntil' => -1, 'State' => 1]);
    }

    public function userProfileServiceUpdateUserProfile($call)
    {
        $profile = $call->userProfile;
        $this->userProfiles[$profile->userId] = $profile;
        return true;
    }

    public function userProfileServiceGetAllUserProfilesInGateway()
    {
        return array_map(fn ($username) => $this->userProfileServiceGetUserProfileById((object) ['userId' => $username]), array_keys(accounts()));
    }

    public function userProfileServiceDoesUserExist($call)
    {
        return isset(accounts()[$call->userId]);
    }

    public function tenantProfileServiceGetAllGateways()
    {
        return array_values($this->gateways);
    }

    public function tenantProfileServiceGetGateway($call)
    {
        return $this->gateways[$call->airavataInternalGatewayId];
    }

    public function tenantProfileServiceGetAllGatewaysForUser($call)
    {
        return array_values(array_filter($this->gateways, fn ($gateway) => $gateway->requesterUsername === $call->requesterUsername));
    }

    public function tenantProfileServiceAddGateway($call)
    {
        foreach ($this->gateways as $gateway) {
            if ($gateway->gatewayId === $call->gateway->gatewayId) {
                throw new \Airavata\Service\Profile\Tenant\CPI\Error\TenantProfileServiceException(['message' => 'Gateway exists']);
            }
        }
        $id = $call->gateway->airavataInternalGatewayId = $this->newId('internal');
        $call->gateway->requestCreationTime = self::EPOCH_MS;
        $this->gateways[$id] = $call->gateway;
        return $id;
    }

    public function tenantProfileServiceUpdateGateway($call)
    {
        $this->gateways[$call->updatedGateway->airavataInternalGatewayId] = $call->updatedGateway;
        return true;
    }

    public function iamAdminServicesSetUpGateway($call)
    {
        return $call->gateway;
    }

    public function iamAdminServicesRegisterUser($call)
    {
        $accounts = accounts();
        $accounts[$call->username] = newAccount($call->username, $call->firstName, $call->lastName, $call->emailAddress, false, []);
        saveAccounts($accounts);
        return true;
    }

    public function iamAdminServicesIsUserEnabled($call)
    {
        return accounts()[$call->username]['enabled'];
    }

    public function iamAdminServicesEnableUser($call)
    {
        $accounts = accounts();
        $accounts[$call->username]['enabled'] = true;
        saveAccounts($accounts);
        return true;
    }

    public function iamAdminServicesResetUserPassword($call)
    {
        $accounts = accounts();
        $accounts[$call->username]['password'] = $call->newPassword;
        saveAccounts($accounts);
        return true;
    }

    public function iamAdminServicesAddRoleToUser($call)
    {
        $accounts = accounts();
        $accounts[$call->username]['roles'][] = $call->roleName;
        saveAccounts($accounts);
        return true;
    }

    public function iamAdminServicesGetUsersWithRole($call)
    {
        $withRole = array_filter(accounts(), fn ($account) => in_array($call->roleName, $account['roles']));
        return array_map(fn ($username) => $this->userProfileServiceGetUserProfileById((object) ['userId' => $username]), array_keys($withRole));
    }
}
