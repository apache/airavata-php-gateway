<?php

use Airavata\Model\Data\Replica\ReplicaLocationCategory;

/** Finds a file or directory in the experiment data that the signed-in user may read. */
class StoredFile
{
    /**
     * @param string $path relative to the experiment data directory
     * @param string|null $experimentId experiment through which another user's file is read
     * @return string|null absolute path without symbolic links; null if the user may not read it or it does not exist
     */
    public static function find($path, $experimentId = null)
    {
        return self::ifReadable(self::root() . '/' . $path, $experimentId);
    }

    /** As find(), for the copy of a data product that the gateway stores. */
    public static function findDataProduct($uri, $experimentId = null)
    {
        $dataProduct = Airavata::getDataProduct(Session::get('authz-token'), $uri);
        foreach ($dataProduct->replicaLocations as $replica) {
            if ($replica->replicaLocationCategory == ReplicaLocationCategory::GATEWAY_DATA_STORE) {
                return self::ifReadable(parse_url($replica->filePath, PHP_URL_PATH), $experimentId);
            }
        }
        return null;
    }

    private static function ifReadable($path, $experimentId)
    {
        $file = $path ? realpath($path) : false;
        $isReadable = $file && (self::isWithin($file, self::directoryOf(Session::get('username')))
            || ($experimentId && self::isInExperiment($file, $experimentId)));
        return $isReadable ? $file : null;
    }

    private static function root()
    {
        return rtrim(Config::get('pga_config.airavata')['experiment-data-absolute-path'], '/');
    }

    private static function directoryOf($username)
    {
        $isDirectoryName = preg_match('#^(?!\.{0,2}$)[^/]+$#', (string) $username);
        return $isDirectoryName ? self::root() . '/' . $username : null;
    }

    private static function isInExperiment($file, $experimentId)
    {
        try {
            $experiment = ExperimentUtilities::get_experiment($experimentId);
        } catch (Exception $exception) {
            return false;
        }
        // The owner chooses the data directory of an experiment, so it must also be the owner's own.
        return $experiment && ExperimentUtilities::user_can_read($experiment)
            && self::isWithin($file, self::directoryOf($experiment->userName))
            && self::isWithin($file, $experiment->userConfigurationData->experimentDataDir);
    }

    private static function isWithin($file, $directory)
    {
        $directory = $directory ? realpath($directory) : false;
        return $directory && str_starts_with("$file/", "$directory/");
    }
}
