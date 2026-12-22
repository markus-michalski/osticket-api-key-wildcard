<?php
class ApiController
{
    /** @var string|null X-API-Key header of the current request */
    public static $apiKey;

    /** @var string Address the current request comes from */
    public static $remoteAddr = '';

    /** @var string|null Code and message of the last exerr() */
    public static $lastError;

    // Stands for osTicket's own check: the result only tells that it ran
    function requireApiKey()
    {
        return 'core key check';
    }

    function getApiKey()
    {
        return self::$apiKey;
    }

    function getRemoteAddr()
    {
        return self::$remoteAddr;
    }

    // osTicket ends the request here; the stub returns the code instead
    function exerr($code, $message)
    {
        self::$lastError = "$code $message";
        return $code;
    }
}

/** Row of the api_key table */
class API
{
    /** @var array Rows of the api_key table by id */
    public static $rows = [];

    private $ht;

    function __construct(array $ht)
    {
        $this->ht = $ht;
    }

    // Like osTicket: no key for an empty or unknown id
    static function lookup($id)
    {
        return ($id && is_numeric($id) && isset(self::$rows[$id])) ? new API(self::$rows[$id]) : null;
    }

    function isActive()
    {
        return $this->ht['isactive'];
    }

    function canCreateTickets()
    {
        return $this->ht['can_create_tickets'] ?? 1;
    }

    function getIPAddr()
    {
        return $this->ht['ipaddr'];
    }
}

function __($text)
{
    return $text;
}

define('API_KEY_TABLE', 'ost_api_key');

// Every SQL statement sent through db_query(). Set through $GLOBALS: the
// tests load this file from inside a method
$GLOBALS['queries'] = [];

// Like osTicket: escaped and wrapped in single quotes
function db_input($value)
{
    return "'" . str_replace(["\\", "'"], ["\\\\", "\\'"], (string) $value) . "'";
}

/**
 * Answers the key lookup from API::$rows: the ids of the rows whose apikey
 * equals the quoted value after "apikey=". Further conditions are recorded
 * in $queries, not evaluated.
 */
function db_query($sql)
{
    global $queries;
    $queries[] = $sql;

    $ids = [];
    if (preg_match("/apikey='((?:[^'\\\\]|\\\\.)*)'/", $sql, $m)) {
        $key = stripslashes($m[1]);
        foreach (API::$rows as $id => $row) {
            if ($row['apikey'] === $key) {
                $ids[] = [$id];
            }
        }
    }

    return new ArrayIterator($ids);
}

function db_num_rows($res)
{
    return count($res);
}

function db_fetch_row($res)
{
    $row = $res->current();
    $res->next();

    return $row;
}
