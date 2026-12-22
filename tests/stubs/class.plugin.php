<?php
// Stand-ins for the parts of osTicket the tests touch
class Plugin
{
    var $config;

    /** @var PluginInstance[] */
    public $instances = [];

    /** @var array|null Errors addInstance() reports instead of creating one */
    public $addInstanceErrors;

    /** @var array|null Errors of saving the new instance's settings, which osTicket returns anyway */
    public $instanceUpdateErrors;

    /** @var bool Saving the new instance fails without reporting an error */
    public $instanceStaysDisabled = false;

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
        // Like osTicket 1.18 on PHP 8: PluginConfig::store() counts $errors,
        // fails on null and the instance stays disabled, but is returned
        if ($errors === null) {
            $errors = ['err' => 'count(): Argument #1 ($value) must be of type Countable|array, null given'];
        } elseif ($this->instanceUpdateErrors) {
            $errors = $this->instanceUpdateErrors;
        } elseif (!$this->instanceStaysDisabled) {
            // Like osTicket: saving the settings form writes every field
            // through the instance config. On an admin request a checkbox
            // that is not in $vars is saved as unchecked.
            $class = $this->config_class;
            foreach ((new $class(null))->getOptions() as $key => $field) {
                $value = $field instanceof BooleanField
                    ? (empty($vars[$key]) ? '0' : '1')
                    : (string) ($vars[$key] ?? '');
                $instance->getConfig()->set($key, $value);
            }
            $instance->enabled = (bool) $vars['isactive'];
        }
        return $instance;
    }
}

class PluginManager
{
    // Like osTicket: the argument is the numeric id of the plugin row
    static function lookup($id)
    {
        return null;
    }
}

class FormField
{
    public $options;

    function __construct(array $options)
    {
        $this->options = $options;
    }
}

class BooleanField extends FormField
{
}

class PluginInstance
{
    public $id;
    public $vars;
    public $enabled = false;
    private $config;

    function __construct($id, $vars)
    {
        $this->id = $id;
        $this->vars = $vars;
    }

    function isEnabled()
    {
        return $this->enabled;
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

    /** @var string[] Keys the database refuses to write */
    public static $failingKeys = [];

    public $namespace;
    private $instance;

    /** @var array Rows of the namespace when this object was created */
    private $loaded;

    function __construct($namespace = null)
    {
        $this->namespace = $namespace;
        $this->loaded = self::$store[(string) $namespace] ?? [];
    }

    function getOptions()
    {
        return [];
    }

    // Like osTicket's Config::get(): only what was loaded or updated
    function get($key)
    {
        return $this->loaded[$key] ?? null;
    }

    // Like osTicket's Config::set(): a loaded row is updated; any other key
    // is inserted, not cached, and fails silently when the row exists
    function set($key, $value)
    {
        $namespace = (string) $this->namespace;
        $isLoaded = array_key_exists($key, $this->loaded);

        if (in_array($key, self::$failingKeys, true)
            || (!$isLoaded && isset(self::$store[$namespace][$key]))) {
            return null;
        }

        self::$store[$namespace][$key] = $value;
        if ($isLoaded) {
            $this->loaded[$key] = $value;
        }
        return $value;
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
