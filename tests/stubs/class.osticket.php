<?php
/**
 * Like osTicket's osTicket class: a log entry is stored only when its level
 * is not above the system log level (1 Error, 2 Warning, 3 Debug; osTicket
 * installs with 2).
 */
class OsTicketStub
{
    /** @var int System log level */
    public $logLevel = 2;

    /** @var array[] Stored entries: [level, title, message, alert] */
    public $log = [];

    function logDebug($title, $message, $force = false)
    {
        return $this->log(3, $title, $message, false, $force);
    }

    function logInfo($title, $message, $alert = false)
    {
        return $this->log(3, $title, $message, $alert);
    }

    function logWarning($title, $message, $alert = true)
    {
        return $this->log(2, $title, $message, $alert);
    }

    private function log($level, $title, $message, $alert, $force = false)
    {
        if ($this->logLevel < $level && !$force) {
            return false;
        }
        $this->log[] = [$level, $title, $message, $alert];

        return true;
    }
}

// Set through $GLOBALS: the tests load this file from inside a method
$GLOBALS['ost'] = new OsTicketStub();
