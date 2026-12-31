<?php
require_once __DIR__ . "/lmtools_lib.php";
require_once __DIR__ . "/common.php";

// Currently supported: "flexlm", "mathematica"
class lmtools extends lmtools_lib {

    private const CLI_BINARY  = "%CLI_BINARY%";
    private const CLI_SERVER  = "%CLI_SERVER%";
    private const CLI_FEATURE = "%CLI_FEATURE%";
    private $lm_binaries = array();
    private $stdout_cache;
    private $fp;
    private $process;
    private $cli;
    private $regex;
    public $err;

    /* Not currently in use and needs updating to permit hostname and ipv4.
       This also includes lmtools_lib::$_namecheck_regex[].                   */
    // static public function validate_servername($name, $lm, &$is_valid, &$format) {
    //     $pattern  = lmtools_lib::$_namecheck_regex[$lm]['pattern'];
    //     $is_valid = preg_match($pattern, $name);
    //     $format   = lmtools_lib::$_namecheck_regex[$lm]['format'];
    // }

    public function __construct() {
        clearstatcache();
        // $this->lm_binaries[license manager] = binary_executable
        // binary_executable is 'path/file' and found in config.php
        foreach (lmtools_lib::LM_SUPPORTED as $supported) {
            global ${$supported['bin']}; // expected to be defined in config.php
            if (isset($supported['lm']) && isset(${$supported['bin']}) && is_executable(${$supported['bin']})) {
                $binary = ${$supported['bin']};
                // lmutil picks its command from the name it is started with and
                // does not split it on "/": it then only prints its usage.
                if (PHP_OS_FAMILY === "Windows") $binary = str_replace("/", "\\", $binary);
                $this->lm_binaries[$supported['lm']] = $binary;
            }
        }

        $this->stdout_cache = "";
        $this->fp      = null;
        $this->process = null;
        $this->cli   = null;
        $this->regex = null;
        $this->err   = null;
    }

    public function __destruct() {
        $this->cli_close();
    }

    public function is_available(string $lm) {
        return isset($this->lm_binaries[$lm]);
    }

    public function list_all_available() {
        $all_lm_available = array_keys($this->lm_binaries);
        sort($all_lm_available, SORT_STRING | SORT_FLAG_CASE);
        return $all_lm_available;
    }

    public function lm_open(string $lm, string $cmd, string $server, string $feature="") {
        $this->cli_close();
        switch (false) {
        case $this->lm_check($lm):
        case $this->set_command($cmd, $lm):
            return false;
        }

        // The server name is passed to the license manager binary: never
        // let it be read as a command line option or a file path.
        if (preg_match('/^(?!-)[A-Za-z0-9@._,:\-]+\z/', $server) !== 1) {
            $this->cli = null;
            $this->regex = null;
            $this->err = "lmtools.php: Invalid server name.";
            return false;
        }

        $this->stdout_cache = "";
        $replacements = array(
            self::CLI_BINARY  => $this->lm_binaries[$lm],
            self::CLI_SERVER  => $server,
            self::CLI_FEATURE => $feature
        );
        $command = array_map(fn($arg) => strtr($arg, $replacements), $this->cli);

        // An array command is executed directly, without any shell.
        $null_device = PHP_OS_FAMILY === "Windows" ? "NUL" : "/dev/null";
        $descriptors = array(0 => array("file", $null_device, "r"), 1 => array("pipe", "w"));
        $process = proc_open($command, $descriptors, $pipes);

        if ($process === false) {
            $this->cli = null;
            $this->regex = null;
            $this->err = "lmtools.php: Cannot run \"{$command[0]}\"";
            return false;
        }

        $this->process = $process;
        $this->fp = $pipes[1];
        $this->err = null;
        return true;
    }

    public function lm_nextline($patterns=array(0)) {
        if (is_scalar($patterns)) $patterns = array($patterns);
        switch (true) {
        case !is_resource($this->fp) || get_resource_type($this->fp) !== "stream":
            $this->err = "lmtools.php: No license manager is open.";
            return false;
        case is_null($this->cli):
            $this->err = "lmtools.php: LMtool object CLI not set.";
            return false;
        case is_null($this->regex) || count(array_intersect_key(array_flip($patterns), $this->regex)) !== count($patterns):  // ensure all requested regex patterns exist.
            $this->err = "lmtools.php: Unknown regex patterns for current license manager or command.";
            return false;
        }

        while (($line = fgets($this->fp)) !== false) {
            $line = rtrim($line, "\r\n");  // Windows tools end lines with CRLF.
            foreach ($patterns as $pattern) {
                if (preg_match($this->regex[$pattern], $line, $matches) === 1) {
                    $matches = array_filter($matches, function($key) {return is_string($key);}, ARRAY_FILTER_USE_KEY);
                    array_walk($matches, function(&$val, $key) {$val = trim($val);});
                    $matches['_matched_pattern'] = $pattern;
                    return $matches;
                }
            }
        }

        $this->cli_close();
        $this->cli   = null;
        $this->regex = null;
        $this->err   = null;
        return null;
    }

    public function lm_regex_matches(&$pattern, &$matches) {
        $pattern = null;
        $matches = null;
        if (!is_resource($this->fp) || is_null($this->regex)) return null;

        $this->new_stdout_cache();
        foreach($this->regex as $name=>$preg) {
            if (preg_match($preg, $this->stdout_cache, $found) === 1) {
                $pattern = $name;
                $matches = array_filter($found, function($key) {return is_string($key);}, ARRAY_FILTER_USE_KEY);
                return true;
            }
        }

        // No regex matches found in stdout cache
        return null;
    }

    private function new_stdout_cache() {
        // Windows tools end lines with CRLF, which "$" in the regexes rejects.
        $this->stdout_cache = str_replace("\r\n", "\n", (string) stream_get_contents($this->fp));
    }

    private function lm_check($lm) {
        if (!isset($this->lm_binaries[$lm])) {
            $this->err = "lmtools.php: License Manager \"{$lm}\" not available.";
            return false;
        }

        $this->err = null;
        return true;
    }

    private function cli_close() {
        if (is_resource($this->fp)) fclose($this->fp);
        if (is_resource($this->process)) proc_close($this->process);
        $this->fp = null;
        $this->process = null;
    }

    private function set_command($cmd, $lm) {
        $commands = property_exists(lmtools_lib::class, $cmd) ? lmtools_lib::${$cmd} : array();
        if (!isset($commands[$lm])) {
            $this->err = "Unknown command or license manager.";
            return false;
        }

        $this->cli   = $commands[$lm]['cli'];
        $this->regex = $commands[$lm]['regex'];
        $this->err = null;
        return true;
    }

    static public function get_license_usage_array(string $lm, string $server, int $detail_level=2) {
        /* Returned array structure

           [$i] int index
            |-- ['feature_name']       string
            |-- ['num_total_licenses'] string
            |-- ['num_licenses_used']  string
            |-- ['num_reservations']   string
            |-- ['num_checkouts']      string
            |-- ['num_queued']         string
            |-- ['checkouts']
                     |-- [$j] int index
                          |-- ['user']         string
                          |-- ['host']         string
                          |-- ['num_licenses'] string
                          |-- ['timespan']     DateInterval object
            |-- ['queued']
                     |-- [$k] int index
                         |-- ['user']       string
                         |-- ['host']       string
                         |-- ['num_queued'] string
            |-- ['reservations']
                     |-- [$l] int index
                          |-- ['num_reserved'] string
                          |-- ['reserved_for'] string

        NOTES
        * num_licenses_used is the number of licenses used as reported by the
          license manager.  Depending on the license manager, this report may
          include reserved licenses not yet checked out.
        * num_checkouts is a calculated count of license checkouts by users.
          This does NOT include unused reserved licenses.
        */
        $obj = new lmtools();
        $obj->lm_open($lm, "self__get_license_usage_array", $server);
        $used_licenses = array();

        if ($lm === "flexlm") {
            switch ($detail_level) {
            case 1:
                $detail_list = array('users_counted', 'users_uncounted', 'details');
                break;
            case 2:
                $detail_list = array('users_counted', 'users_uncounted', 'details', 'queued', 'reservations');
                break;
            default:
                error_log("lmtools.php: Unknown detail level: {$detail_level}");
                return false;
            }

            $i = -1;
            $lmdata = $obj->lm_nextline($detail_list);
            if ($lmdata === false) {
                error_log((string) $obj->err);
                return false;
            }

            while (!is_null($lmdata)) {
                if (array_key_exists('_matched_pattern', $lmdata)) {
                    switch ($lmdata['_matched_pattern']) {
                    case "users_counted":
                        $i++;
                        $j = 0;
                        $k = 0;
                        $l = 0;
                        $used_licenses[$i]['feature_name']      = $lmdata['feature'];
                        $used_licenses[$i]['num_licenses']      = $lmdata['total_licenses'];
                        $used_licenses[$i]['num_licenses_used'] = $lmdata['used_licenses'];
                        $used_licenses[$i]['num_checkouts']     = "0";
                        $used_licenses[$i]['num_queued']        = "0";
                        $used_licenses[$i]['num_reservations']  = "0";
                        break;
                    case "users_uncounted":
                        $i++;
                        $j = 0;
                        $k = 0;
                        $l = 0;
                        $used_licenses[$i]['feature_name']      = $lmdata['feature'];
                        $used_licenses[$i]['num_licenses']      = "uncounted";
                        $used_licenses[$i]['num_licenses_used'] = "uncounted";
                        $used_licenses[$i]['num_checkouts']     = "0";
                        $used_licenses[$i]['num_queued']        = "0";
                        $used_licenses[$i]['num_reservations']  = "0";
                        break;
                    case "details":
                        if ($i < 0) break;  // No feature line seen yet.
                        $used_licenses[$i]['checkouts'][$j]['user']     = $lmdata['user'];
                        $used_licenses[$i]['checkouts'][$j]['host']     = $lmdata['host'];
                        $used_licenses[$i]['checkouts'][$j]['timespan'] = lmtools_lib::get_dateinterval($lmdata['date'], $lmdata['time'], null);
                        if (array_key_exists('num_licenses', $lmdata)) {
                            $used_licenses[$i]['num_checkouts'] = (string) ((int) $used_licenses[$i]['num_checkouts'] + (int) $lmdata['num_licenses']);
                            $used_licenses[$i]['checkouts'][$j]['num_licenses'] = $lmdata['num_licenses'];
                        } else {
                            $used_licenses[$i]['num_checkouts'] = (string) ((int) $used_licenses[$i]['num_checkouts'] + 1);
                            $used_licenses[$i]['checkouts'][$j]['num_licenses'] = "1";
                        }
                        $j++;
                        break;
                    case "queued":
                        if ($i < 0) break;
                        $used_licenses[$i]['num_queued'] = (string) ((int) $used_licenses[$i]['num_queued'] + (int) $lmdata['num_queued']);
                        $used_licenses[$i]['queued'][$k]['user']       = $lmdata['user'];
                        $used_licenses[$i]['queued'][$k]['host']       = $lmdata['host'];
                        $used_licenses[$i]['queued'][$k]['num_queued'] = $lmdata['num_queued'];
                        $k++;
                        break;
                    case "reservations":
                        if ($i < 0) break;
                        $used_licenses[$i]['num_reservations'] = (string) ((int) $used_licenses[$i]['num_reservations'] + (int) $lmdata['num_reservations']);
                        $used_licenses[$i]['reservations'][$l]['num_reserved'] = $lmdata['num_reservations'];
                        $used_licenses[$i]['reservations'][$l]['reserved_for'] = $lmdata['reserved_for'];
                        $l++;
                        break;
                    }
                }

                $lmdata = $obj->lm_nextline($detail_list);
                if ($lmdata === false) {
                    error_log((string) $obj->err);
                    return false;
                }
            }

            return $used_licenses;
        } else if ($lm === "mathematica") {
            switch ($detail_level) {
            case 1:
                $detail_list = array('users_counted');
                break;
            case 2:
                $detail_list = array('users_counted', 'details');
                break;
            default:
                error_log("lmtools.php: Unknown detail level: {$detail_level}");
                return false;
            }

            $lmdata = $obj->lm_nextline($detail_list);
            if ($lmdata === false) {
                error_log((string) $obj->err);
                return false;
            }
            while (!is_null($lmdata)) {
                switch ($lmdata['_matched_pattern']) {
                case "users_counted":
                    $used_licenses[] = array(
                        'feature_name'      => $lmdata['feature'],
                        'num_licenses'      => $lmdata['total_licenses'],
                        'num_licenses_used' => $lmdata['used_licenses'],
                        'num_checkouts'     => "0"
                    );
                    break;
                case "details":
                    $i = array_search($lmdata['feature'], array_column($used_licenses, 'feature_name'), true);
                    if ($i === false) break;
                    $used_licenses[$i]['checkouts'][] = array(
                        'user'         => $lmdata['user'],
                        'host'         => $lmdata['host'],
                        'timespan'     => lmtools_lib::get_dateinterval(null, null, $lmdata['duration']),
                        'num_licenses' => "1"
                    );
                    $used_licenses[$i]['num_checkouts'] = (string) ((int) $used_licenses[$i]['num_checkouts'] + 1);
                    break;
                }

                $lmdata = $obj->lm_nextline($detail_list);
                if ($lmdata === false) {
                    error_log((string) $obj->err);
                    return false;
                }
            }

            return $used_licenses;
        }

        error_log("lmtools.php: unknown license manager: {$lm}");
        return false;
    }
}
?>
