<?php

namespace MvcLite;
/*
 * To change this license header, choose License Headers in Project Properties.
 * To change this template file, choose Tools | Templates
 * and open the template in the editor.
 */

/**
 * Description of class
 *
 * @author chanhong
 */

use MvcLite\CCore;

class CDebug
{
    private const DEFAULT_LOG_RETENTION_DAYS = 7;

    private static ?CConfig $cfg = null;  // static property since all methods are static

    /**
     * @var array<string, string> Tracks directories already pruned on the current date in this request.
     */
    private static array $prunedDirs = [];

    public static function init(): void
    { // use this or use static variable
        if (isset(self::$cfg))
            return;  // already initialized
        if (CCore::getContainer()->has('cfg')) {
            self::$cfg = CCore::getContainer()->make('cfg');
        }
    }

    public static function IsDebug()
    {
        $ret = false;
        if ((\_MVCDEBUG == true)
               || CUtil::isEqInList(CSecs::winUser(), CSetting::get("weblogin", "L"), '|')) // selective, only allow winuser listed in weblogin to see dmsg
        {
            $ret = true;
        }
        return $ret;
    }
    public static function dTrace()
    {

        $str = "<br />[dTrace]";
        foreach (debug_backtrace() as $row) {
            $str .= "<br />FILE: " . $row['file'] . " FUNC: " . $row['function'] . " LINE: " . $row['line'] . " ARGS: " . print_r($row['args'], true);
        }
        return $str;
    }
    public static function debug($iVar, $iStr = "", $iFormat = null)
    {
        if (self::IsDebug() == true) {
            return self::_debug($iVar, $iStr, $iFormat);
        }
    }

    public static function _debug($iVar, $iStr = "", $iFormat = "")
    {

        $str = $dTrace = "";

        (!empty($iStr) and strtolower($iStr) == "dtrace") ? $dTrace = "dtrace" : $dTrace = "";
        (!empty($iStr) and strtolower($iStr) <> "dtrace") ? $preText = "[-" . strtoupper($iStr) . "-] " : $preText = "";

        if (!empty($iVar)) {
            if (is_array($iVar) or (is_object($iVar)))
                $iVar = print_r($iVar, true);
            
            if (!empty($dTrace))
                $dTrace = self::dTrace();
            (empty($iFormat)) ? $str = $preText . $iVar : $str = "<pre>" . $preText . $iVar . "</pre>";
        }
        $ret = $str . $dTrace . " ";

        //        $ret = print_r($ret, true);                

        // Write to file log
        $logDir = (string) (CSetting::get('logdir') ?: DOCROOT . 'db/logs'); // use setting if available, otherwise default to DOCROOT/db/logs
//        $logDir = dirname(dirname(dirname(dirname(__DIR__)))) . '/db/logs'; // 4 dirname to get to root from Lib/mvclite/src
        @mkdir($logDir, 0775, true); // Create logs directory if it doesn't exist
        self::pruneOldLogs($logDir);

        $logFile = $logDir . '/debug_' . date('Y-m-d') . '.log';
        $fileHandle = @fopen($logFile, 'a');
        if ($fileHandle) {
            fwrite($fileHandle, date('Y-m-d H:i:s') . " - " . $ret . "\n");
            fclose($fileHandle);
        }

        // Limit session debug to screen-full amount to prevent clutter - reset periodically
        $screenFullLines = 20; // Reset after ~20 lines (typical screen height)
        $maxScreenSize = 25600; // ~25KB per screen for on-screen display

        $session = CCore::getSessionStore();
        $currentLog = $session->get('dmsg', '');
        if (empty($currentLog)) {
            $session->set('dmsg', $ret);
            $session->set('debug_resets', 0);
            $session->set('debug_logs', []);
        } else {
            $currentSize = strlen($currentLog);
            $lineCount = substr_count($currentLog, "\n");

            // Reset when approaching screen-full
            if ($currentSize >= $maxScreenSize || $lineCount >= $screenFullLines) {
                // Log the debug session to array before resetting
                $debugLogs = $session->get('debug_logs', []);
                $debugLogs = is_array($debugLogs) ? $debugLogs : [];
                $debugResets = (int) $session->get('debug_resets', 0);
                $debugLogs[] = [
                    'timestamp' => date('Y-m-d H:i:s'),
                    'line_count' => $lineCount,
                    'size_kb' => round($currentSize / 1024, 2),
                    'reset_num' => $debugResets + 1
                ];

                // Keep only last 10 debug logs to prevent array bloat
                if (count($debugLogs) > 10) {
                    array_shift($debugLogs);
                }

                // Reset on-screen debug
                $session->set(
                    'dmsg',
                    "[SCREEN RESET - " . ($debugResets + 1) . " | " . $lineCount . " lines logged]\n" . $ret
                );
                $session->set('debug_logs', $debugLogs);
                $session->set('debug_resets', $debugResets + 1);
            } else {
                $session->set('dmsg', $currentLog . $ret);
            }
        }
        return $ret;
    }
    public static function cdebug_debug($iVar, $iStr = "", $iFormat = null)
    {
        //              print(print_r($this->cfg->get('dmsg'),true));     //DI??
        $sVar = "";
        (!empty($iStr) and strtolower($iStr) == "dtrace") ? $dTrace = "dtrace" : $dTrace = "";
        if (!empty($dTrace))
            $dTrace = self::dTrace();

        (!empty($iStr) and strtolower($iStr) <> "dtrace") ? $preText = "[-" . strtoupper($iStr) . "-] " : $preText = "";
        if (!empty($iVar)) {
            if (is_array($iVar) or (is_object($iVar)))
                $sVar = print_r($iVar, true);
            $session = CCore::getSessionStore();
            $debugMessage = $session->get('dmsg', '');
            (!empty($debugMessage))
                ? $sVar .= self::isTruncateDebug($debugMessage)
                : $sVar = "";
            $str = $preText . $sVar;
            if (!empty($iFormat) && strlen($iFormat) > 0)
                $str = "<pre>" . $str . "</pre>";
            if (CString::IsEmpty($str) == false) {
                $sVar = $str . $dTrace . " ";
            }
        }
        if (!isset($session)) {
            $session = CCore::getSessionStore();
            $debugMessage = $session->get('dmsg', '');
        }
        $session->set('dmsg', !empty($debugMessage) ? $debugMessage . $sVar : $sVar);
    }

    public static function isTruncateDebug($iVar)
    {
        //        $this->cfg->get('dmsg.maxlines) // DI??

        $trunSize = CConfig::$_cfg['dmsg']['maxlines'] * CConfig::$_cfg['dmsg']['maxscreen'];
        if (!empty($iVar) && strlen($iVar) > 0) {
            $bs = strlen($iVar);
            if ($bs >= $trunSize) {
                $iVar = self::dLogReset($iVar);
            }
        }
        return $iVar;
    }

    public static function dLogReset($iVar)
    {

        //print ($iVar);
        if (empty($iVar)) {
            CConfig::$_cfg['debug']['resets'] = 0;
            CConfig::$_cfg['debug']['logs'] = [];
        } else {
            // Write to file log
            $logDir = dirname(dirname(dirname(__DIR__))) . '/db/logs';
            @mkdir($logDir, 0775, true); // Create logs directory if it doesn't exist
            $logFile = $logDir . '/debug_' . date('Y-m-d') . '.log';
            $fileHandle = @fopen($logFile, 'a');
            $currentSize = strlen($iVar);
            //            $lineCount = substr_count($iVar, "<br>",0,CConfig::$_cfg['dmsg']['maxscreen']); // "\n"
            $lineCount = ceil(strlen($iVar) / CConfig::$_cfg['dmsg']['maxscreen']);
            //            print " size: " . $currentSize . " lc: " . $lineCount;

            // Reset when approaching screen-full
            // Log the debug session to array before resetting
            // $this->cfg->get('debug.logs]') = []; // DI??
            if (empty(CConfig::$_cfg['debug']['logs'])) {
                CConfig::$_cfg['debug']['logs'] = [];
            }
            // how did this get into debug dmsg?
            (!empty(CConfig::$_cfg['debug']['resets']))
                ? CConfig::$_cfg['debug']['resets'] = (int) CConfig::$_cfg['debug']['resets'] + 1
                : CConfig::$_cfg['debug']['resets'] = 1;

            CConfig::$_cfg['debug']['logs'][] = [
                'timestamp' => date('Y-m-d H:i:s'),
                'line_count' => $lineCount,
                'size_kb' => round($currentSize / 1024, 2),
                'reset_num' => (int) CConfig::$_cfg['debug']['resets'] + 1
            ];
            // Keep only last 10 debug logs to prevent array bloat
            if (count(CConfig::$_cfg['debug']['logs']) > 10) {
                array_shift(CConfig::$_cfg['debug']['logs']);
            }
            // Reset on-screen debug
            $rbuff = "[RESET - " . (int) CConfig::$_cfg['debug']['resets'] + 1
                . " | " . $lineCount . " lines logged]";
            if ($fileHandle) {
                fwrite($fileHandle, date('Y-m-d H:i:s') . ": " . $rbuff . "\n[" . $iVar . "]\n");
                fclose($fileHandle);
            }
            $iVar = ""; // Clear current debug for new session
        }
        return $iVar;
    }


    public static function dReset_log($ret)
    {
        // Write to file log
        $logDir = dirname(dirname(dirname(__DIR__))) . '/db/logs';
        @mkdir($logDir, 0775, true); // Create logs directory if it doesn't exist
        $logFile = $logDir . '/debug_' . date('Y-m-d') . '.log';
        $fileHandle = @fopen($logFile, 'a');
        if ($fileHandle) {
            fwrite($fileHandle, date('Y-m-d H:i:s') . " - " . $ret . "\n");
            fclose($fileHandle);
        }

        $session = CCore::getSessionStore();
        $debugMessage = $session->get('dmsg', '');
        if (empty($debugMessage)) {
            CConfig::$_cfg['debug']['resets'] = 0;
            CConfig::$_cfg['debug']['logs'] = [];
        } else {
            $currentSize = strlen($debugMessage);
            $lineCount = substr_count($debugMessage, "<br>"); // "\n"
            //            print " size: " . $currentSize . " lc: " . $lineCount;

            // Reset when approaching screen-full
            if (
                $currentSize >= CConfig::$_cfg['dmsg']['maxscreen']
                || $lineCount >= CConfig::$_cfg['dmsg']['maxlines']
            ) {

                if ($currentSize >= CConfig::$_cfg['dmsg']['maxscreen']) {
                    $trun = substr($debugMessage, -strlen($debugMessage) - substr_count($debugMessage, "<br>"));
                    $debugMessage = $trun;
                    $session->set('dmsg', $debugMessage);

                    // Log the debug session to array before resetting

                    if (empty(CConfig::$_cfg['debug']['logs'])) {
                        CConfig::$_cfg['debug']['logs'] = [];
                    }
                    // how did this get into debug dmsg?
                    (!empty(CConfig::$_cfg['debug']['resets']))
                        ? CConfig::$_cfg['debug']['resets'] = (int) CConfig::$_cfg['debug']['resets'] + 1
                        : CConfig::$_cfg['debug']['resets'] = 1;

                    CConfig::$_cfg['debug']['logs'][] = [
                        'timestamp' => date('Y-m-d H:i:s'),
                        'line_count' => $lineCount,
                        'size_kb' => round($currentSize / 1024, 2),
                        'reset_num' => (int) CConfig::$_cfg['debug']['resets'] + 1
                    ];


                    // Keep only last 10 debug logs to prevent array bloat
                    if (count(CConfig::$_cfg['debug']['logs']) > 10) {
                        array_shift(CConfig::$_cfg['debug']['logs']);
                    }

                    // Reset on-screen debug
                    $debugMessage = "[RESET - " . (int) CConfig::$_cfg['debug']['resets'] + 1
                        . " | " . $lineCount . " lines logged]\n"
                        //                   . $ret
                    ;
                    $session->set('dmsg', $debugMessage);

                    //                $ret = "";
                    $currentSize = strlen($debugMessage);
                    $lineCount = substr_count($debugMessage, "<br>"); // "\n"
                    //                print " size: " . $currentSize . " lc: " . $lineCount;
                }

                //            else {
                //           print (" sz: ".$sz);                
                //           }

            }
            return $ret;
        }
    }

    public static function dShow()
    {
        $sessionValues = CCore::getSessionStore()->all();
        $debugMessage = $sessionValues['dmsg'] ?? '';

        // Display debug messages if they exist
        if (!empty($debugMessage) || !empty(CConfig::$_cfg['debug']['logs'])) {
            echo '<hr style="margin-top: 30px; border-top: 2px solid #ccc;">';
            echo '<div style="background-color: #f5f5f5; padding: 15px; margin-top: 20px; font-size: 11px; font-family: monospace; border: 1px solid #ddd;">';

            // Current debug Messages
            echo '<div style="margin-bottom: 20px;">';
            echo '<strong style="font-size: 13px; color: #333;">?? CURRENT debug LOG (On-Screen):</strong><br>';
            if (!empty($debugMessage)) {
                echo '<div style="max-height: 250px; overflow-y: auto; background-color: white; padding: 10px; border: 1px solid #ccc; margin-top: 5px;">';
                echo nl2br(htmlspecialchars($debugMessage, ENT_QUOTES, 'UTF-8'));
                echo '</div>';
                echo '<br><small style="color: #666;">Lines: ' . count(explode("\n", $debugMessage)) . ' | Size: ' . round(strlen($debugMessage) / 1024, 2) . ' KB</small>';
            } else {
                echo '<em style="color: #999;">No debug messages yet</em>';
            }
            echo '</div>';

            // Session Memory Info
            echo '<div style="margin-bottom: 20px;">';
            echo '<strong style="font-size: 13px; color: #333;">?? SESSION MEMORY:</strong><br>';
            echo 'Debug Resets: <strong>' . (isset(CConfig::$_cfg['debug']['resets']) ? CConfig::$_cfg['debug']['resets'] : 0) . '</strong> | ';
            echo 'Session Size: <strong>' . round(strlen(serialize($sessionValues)) / 1024, 2) . ' KB</strong><br>';
            echo '</div>';

            // Debug Sessions History
            if (!empty(CConfig::$_cfg['debug']['logs'])) {
                echo '<div style="margin-bottom: 20px;">';
                echo '<strong style="font-size: 13px; color: #333;">?? Debug SESSIONS HISTORY:</strong><br>';
                echo '<table style="width: 100%; border-collapse: collapse; margin-top: 5px; font-size: 11px;">';
                echo '<tr style="background-color: #e8e8e8; border-bottom: 1px solid #ccc;">';
                echo '<th style="padding: 5px; text-align: left; border-right: 1px solid #ccc;">Session #</th>';
                echo '<th style="padding: 5px; text-align: left; border-right: 1px solid #ccc;">Lines</th>';
                echo '<th style="padding: 5px; text-align: left; border-right: 1px solid #ccc;">Size</th>';
                echo '<th style="padding: 5px; text-align: left;">Timestamp</th>';
                echo '</tr>';
                foreach (array_reverse(CConfig::$_cfg['debug']['logs']) as $index => $log) {
                    $bgColor = ($index % 2 === 0) ? 'white' : '#f9f9f9';
                    echo "<tr style=\"background-color: {$bgColor}; border-bottom: 1px solid #ddd;\">";
                    echo "<td style=\"padding: 5px; border-right: 1px solid #ccc;\">#{$log['reset_num']}</td>";
                    echo "<td style=\"padding: 5px; border-right: 1px solid #ccc;\">{$log['line_count']}</td>";
                    echo "<td style=\"padding: 5px; border-right: 1px solid #ccc;\">{$log['size_kb']} KB</td>";
                    echo "<td style=\"padding: 5px;\">{$log['timestamp']}</td>";
                    echo '</tr>';
                }
                echo '</table>';
                echo '</div>';
            }

            // Log File Info
            echo '<div style="margin-bottom: 10px;">';
            echo '<strong style="font-size: 13px; color: #333;">?? debug LOG FILE:</strong><br>';
            $logDir = dirname(dirname(dirname(__DIR__))) . '/db/logs';
            $logFile = $logDir . '/debug_' . date('Y-m-d') . '.log';
            if (file_exists($logFile)) {
                $size = filesize($logFile);
                $sizeKb = round($size / 1024, 2);
                $lines = count(file($logFile, FILE_SKIP_EMPTY_LINES));
                echo 'Location: <code style="background: white; padding: 2px 5px; border: 1px solid #ccc;">' . htmlspecialchars($logFile, ENT_QUOTES, 'UTF-8') . '</code><br>';
                echo 'Size: <strong>' . $sizeKb . ' KB</strong> | Lines: <strong>' . $lines . '</strong> | ';
                echo 'Last Modified: <strong>' . date('Y-m-d H:i:s', filemtime($logFile)) . '</strong><br>';
            } else {
                echo 'Log file will be created at: <code style="background: white; padding: 2px 5px; border: 1px solid #ccc;">' . htmlspecialchars($logFile, ENT_QUOTES, 'UTF-8') . '</code>';
            }
            echo '</div>';

            echo '</div>';
        }
    }

    /**
     * Deletes debug_YYYY-MM-DD.log files older than the retention window (default 7 days).
     */
    public static function pruneOldLogs(string $logDir, int $retentionDays = 0, ?\DateTimeImmutable $today = null): int
    {
        if ($logDir === '' || !is_dir($logDir)) {
            return 0;
        }

        if ($retentionDays <= 0) {
            $configured = CSetting::get('log_retention_days');
            $retentionDays = is_numeric($configured) && (int) $configured > 0
                ? (int) $configured
                : self::DEFAULT_LOG_RETENTION_DAYS;
        }

        $referenceDay = ($today ?? new \DateTimeImmutable('today'))->setTime(0, 0, 0);
        $cacheKey = $logDir . '|' . $retentionDays;
        $todayKey = $referenceDay->format('Y-m-d');
        if ($today === null && (self::$prunedDirs[$cacheKey] ?? null) === $todayKey) {
            return 0;
        }

        $cutoff = $referenceDay->modify('-' . ($retentionDays - 1) . ' days');
        $entries = @scandir($logDir);
        if (!is_array($entries)) {
            return 0;
        }

        $deleted = 0;
        foreach ($entries as $entry) {
            if (!preg_match('/^debug_(\d{4}-\d{2}-\d{2})\.log$/', $entry, $matches)) {
                continue;
            }
            $fileDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $matches[1]);
            if ($fileDate === false || $fileDate >= $cutoff) {
                continue;
            }
            $path = rtrim($logDir, '/\\') . DIRECTORY_SEPARATOR . $entry;
            if (is_file($path) && @unlink($path)) {
                $deleted++;
            }
        }

        if ($today === null) {
            self::$prunedDirs[$cacheKey] = $todayKey;
        }

        return $deleted;
    }
}
