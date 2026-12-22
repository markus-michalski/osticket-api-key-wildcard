<?php
// Stand-ins for the parts of osTicket the tests touch
class Plugin
{
    var $config;

    /** @var PluginInstance[] */
    public $instances = [];

    /** @var array|null Errors addInstance() reports instead of creating one */
    public $addInstanceErrors;

    // Like osTicket: cached, replaced by an instance's config when one is given
    function getConfig($instance = null)
    {
        if (!isset($this->config) || $instance) {
            $this->config = $instance ? $instance->getConfig() : new PluginConfig(null);
        }
        return $this->config;
    }

    function getName()
    {
        return 'API Key Wildcard Support';
    }

    function isMultiInstance()
    {
        return true;
    }

    function getNumInstances()
    {
        return count($this->instances);
    }

    function getInstances()
    {
        return $this->instances;
    }

    function addInstance($vars, &$errors)
    {
        if ($this->addInstanceErrors) {
            $errors = $this->addInstanceErrors;
            return false;
        }
        $instance = new PluginInstance(count($this->instances) + 1, $vars);
        $this->instances[] = $instance;
        // Like osTicket: the temporary config is dropped
        $this->config = null;
        return $instance;
    }
}

class PluginInstance
{
    public $id;
    public $vars;
    private $config;

    function __construct($id, $vars)
    {
        $this->id = $id;
        $this->vars = $vars;
    }

    function getConfig()
    {
        if (!$this->config) {
            $this->config = new PluginConfig('plugin.1.instance.' . $this->id);
            $this->config->setInstance($this);
        }
        return $this->config;
    }
}

class PluginConfig
{
    /** @var array Stored values by namespace, like osTicket's config table */
    public static $store = [];

    public $namespace;
    private $instance;

    function __construct($namespace = null)
    {
        $this->namespace = $namespace;
    }

    function get($key)
    {
        return self::$store[(string) $this->namespace][$key] ?? null;
    }

    function set($key, $value)
    {
        self::$store[(string) $this->namespace][$key] = $value;
    }

    function getInstance()
    {
        return $this->instance;
    }

    function setInstance($instance)
    {
        $this->instance = $instance;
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
