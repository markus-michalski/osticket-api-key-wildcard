<?php
// Stand-ins for the parts of osTicket the routing test touches
class Plugin
{
    private $config;

    function getConfig()
    {
        return $this->config ?: ($this->config = new PluginConfig());
    }
}

class PluginConfig
{
    public $values = [];

    function get($key)
    {
        return $this->values[$key] ?? null;
    }

    function set($key, $value)
    {
        $this->values[$key] = $value;
    }
}

class Signal
{
    private static $subscribers = [];

    static function connect($signal, $callable, $class = null)
    {
        self::$subscribers[$signal][] = $callable;
    }

    static function send($signal, $object)
    {
        foreach (self::$subscribers[$signal] ?? [] as $callable) {
            call_user_func($callable, $object);
        }
    }
}

class Dispatcher
{
    public $urls = [];

    function append($url)
    {
        $this->urls[] = $url;
    }

    function resolve($path)
    {
        // Like osTicket, which decodes on every resolve()
        $path = urldecode($path);
        foreach ($this->urls as list($regex, $func, $method)) {
            if ((!$method || $method === $_SERVER['REQUEST_METHOD']) && preg_match("@$regex@", $path, $m)) {
                unset($m[0]);
                return call_user_func_array($func, array_values(array_filter($m, 'is_int', ARRAY_FILTER_USE_KEY)));
            }
        }
        return 'URL not supported';
    }
}

function url($regex, $func, $args = false, $method = false)
{
    return [$regex, $func, $method];
}

function url_post($regex, $func)
{
    return url($regex, $func, false, 'POST');
}

function patterns($prefix, ...$urls)
{
    $dispatcher = new Dispatcher();
    foreach ($urls as $url) {
        $dispatcher->append($url);
    }
    return $dispatcher;
}
