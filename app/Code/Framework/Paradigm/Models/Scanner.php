<?php
namespace Code\Framework\Paradigm\Models;
use Humble;
use Log;
use Environment;
/**
 *
 * Element Scanner
 *
 * Scans for workflow related components
 *
 * PHP version 7.0+
 *
 * @category   Logical Model
 * @package    Framework
 * @author     Rick <rick@humbleprogramming.com>
 */
class Scanner extends Model
{

    use \Code\Framework\Humble\Traits\EventHandler;
    
    private $report            = false;
    private $status            = [];
    private $component         = null;
    private $event_orm         = false;
    private $customAnnotations = [
        'workflow'      => true,
        'use'           => true,
        'tags'          => true,
        'listen'        => true,
        'listener'      => true,
        'event'         => true,
        'auth'          => true,
        'authorization' => true,
        'conf'          => true,
        'config'        => true,
        'cfg'           => true,
        'configuration' => true
    ];	
    private $skip              = [ 
        'MySQL'         => true,
        'ORM'           => true,
        'Postgres'      => true,
        'SQLLite'       => true,
        'SQLServer'     => true
    ];
    
    /**
     * Constructor
     */
    public function __construct() {
        parent::__construct();
        $this->component  = Humble::entity('paradigm/workflow/components');
    }

    /**
     * Required for Helpers, Models, and Events, but not Entities
     *
     * @return system
     */
    public function className() {
        return __CLASS__;
    }

    /**
     * Scans code for workflow components
     * 
     * @param string $code
     * @param bool $report
     * @return $this
     */
    public function scan($resource=false,$report=false) {
        $this->report = $report;
        print("I am scanning $resource\n");
        return $this;
    }
    
    /**
     * Checks to see if the configuration page exists, and if not, creates the page using a template
     * 
     * @param string $uri
     */
    protected function configurationInitializationCheck($uri=false) {
        if ($uri) {
            if (count($parts  = explode('/',$uri))==3) {
                if ($module   = Humble::module($parts[0])) {
                    $mod_path = 'Code/'.$module['package'].'/'.$module['views'].'/'.$parts[1].'/Smarty/'.$parts[2].'.tpl';
                    $cnt_path = 'Code/'.$module['package'].'/'.str_replace('_','/',$module['controllers']).'/'.$parts[1].'.xml';
                    if (!file_exists($cnt_path)) {
                        $result = Humble::exec('Component','componentConfigurationTemplate',['uri' => $uri]);
                    }
                    if (!file_exists($mod_path)) {
                        $base       = Humble::module(\Environment::namespace());
                        $tpl_path   = file_exists('Code/'.$base['package'].'/'.$base['module'].'/etc/template.tpl') ? 'Code/'.$base['package'].'/'.$base['module'].'/etc/template.tpl' : 'Code/Framework/Humble/etc/template.tpl';
                        $this->copy($tpl_path,$mod_path);
                        $this->output("WORKFLOW","Creating configuration template ".$mod_path);
                    }
                }
            }
        }
    }
    
    /**
     * Find just the comment portion of the doc comment
     *
     * @param ReflectionClass $md
     * @param Object $method
     * @return string
     */
    protected function processDocComments($reflection_method=false,$public_method=false,$namespace,$model) {
        $comments   = [];
        if ($reflection_method && $public_method) {
            $skip       = ['/**'=>true, '/'=>true, '*/'=>true, ''=>true, '/**/'=>true];
            try {
                $docComments = explode("\n",$reflection_method->getDocComment());
                foreach ($docComments as $comment) {
                    $comment = trim($comment);                                                      //left align
                    $comment = (substr($comment,0,1)=='*') ? trim(substr($comment,1)) : $comment;   //remove the * if there
                    if (substr($comment,0,1)=='@') {
                        continue;                                                                   //we got an annotation, not looking for that...
                    }
                    if (!isset($skip[$comment])) {
                        $comments[] = $comment;
                    }
                }
            } catch (\ReflectionException $ex) {
             //  \Log::console($ex);
            }
        }
        return implode("\n",$comments);
    }
        
    /**
     * Fetches the document comment (if any) and looks for any of our custom annotations, saving those into an array, and returning that array to the calling routine
     *
     * @param ReflectionClass $md
     * @param Object $method
     * @return array
     */
    protected function fetchCustomAnnotations($reflection_method=false) {
        $components = [];
        try {
            $annotations = explode("\n",$reflection_method->getDocComment());
            foreach ($annotations as $annotation) {
            if ((strpos($annotation,'@workflow')!==false) || (strpos($annotation,'@listen')!==false))  {
                    $components[] = substr($annotation,strpos($annotation,'@')+1);
                }
            }
        } catch (\ReflectionException $ex) {
         //  \Log::console($ex);
        }
        return $components;
    }
    
    /**
     * Extracts meaningful information from the embedded annotations
     * 
     * @param type $reflection_method
     * @param type $public_method
     * @param type $namespace
     * @param type $model
     * @param type $comments
     * @return $this
     */
    protected function processAnnotations($reflection_method=false,$public_method=false,$namespace=false,$model=false,$comments='') {
        if ($reflection_method && $public_method && $namespace && $model) {
            $authorization          = false;
            $listener               = false;
            foreach ($this->fetchCustomAnnotations($reflection_method) as $annotation) {
                $this->component->reset()->setNamespace($namespace)->setComponent($model)->setMethod($public_method->name)->setComment($comments);                 
                $component_type_id  = null;
                $clauses            = explode(' ',$annotation);                
                foreach ($clauses as $clause) {
                    $value = '';
                    if (strpos($clause,'(') && (strpos($clause,')'))) {
                        $data  = explode('(',$clause);
                        $token = $data[0];
                        $data  = explode(')',$data[1]);
                        $value = $data[0];
                    } else {
                        $token = $clause;
                    }
                    switch ($token) {
                        case "workflow"         :   //nop
                                                    break;
                        case "use"              :   $uses = explode(',',strtoupper($value));
                                                    $this->output("WORKFLOW","     Registering Workflow Element ".$public_method->name);
                                                    foreach ($uses as $use) {
                                                        $id = defined('HUMBLE_'.$use) ? constant('HUMBLE_'.$use) : false;
                                                        $this->component->setComponentTypeId(defined('HUMBLE_'.$use) ? constant('HUMBLE_'.$use) : 99);
                                                    }
                                                    break;
                        case "tags"             :
                                                    break;
                        case "listen"           :
                        case "listener"         :   $this->setComponentTypeId(constant('LISTENER'));
                                                    break;  
                        case "event"            :   $this->setEventName($value);
                                                    break;
                        case "auth"             :
                        case "authorization"    :   if (strtolower($value) == 'true') {
                                                        $authorization = true;
                                                    } else if (strtolower($value) == 'false') {
                                                        $authorization = false;
                                                    } else {
                                                        //throw an exception and stop processing
                                                    }
                                                    //what am I actually doing here?
                                                    $this->component->setAuthorization((($authorization) ? 'Y' : 'N'));
                                                    break;
                        case "conf"             :
                        case "config"           :
                        case "cfg"              :
                        case "configuration"    :   $this->component->setConfiguration($value);
                                                    $this->configurationInitializationCheck($value);
                                                    break;
                        case "namespace"        :   $this->component->setNamespace($value);
                                                    break;
                        default                 :   break;
                    }
                }
                $this->component->save();
            }
        }
        return $this;
    }

    /**
     * Will search through a modules PHP components and record any that are
     * listed as being workflow components
     *
     * @param type $class_name
     * @param type $namespace
     * @return $this
     */
    public function registerWorkflowComponents($class_name=false,$namespace=false) {
        if ($namespace = ($namespace) ? $namespace : ($this->getNamespace() ? $this->getNamespace() : false)) { 
            $model     = str_replace('.php','',$class_name);
            if (!(($namespace === 'humble') && (isset($this->skip[$model])))) {   //skips these because they will cause an error when reflection class is instantiated
                print("Scanning ".$namespace.'/'.$model."\n");
                print_r(get_defined_constants());
                if (method_exists($class = Humble::model($namespace.'/'.$model), 'className')) {
                    $reflection = new \ReflectionClass($class->className());
                    $ctr = 0;
                    
                    foreach ($reflection->getMethods(\ReflectionMethod::IS_PUBLIC) as $public_method) {
                        $method            = new \ReflectionMethod($class,$public_method->name);
                        $declaring_class   = $method->getDeclaringClass();
                        $reflection_method = $reflection->getMethod($public_method->name);
                        if ((string)$declaring_class->name !== $reflection->name) {
                            continue; //this skips any methods belonging to the parent class
                        }
                        $comments = $this->processDocComments($reflection_method,$public_method,$namespace,$model);
                        $this->processAnnotations($reflection_method,$public_method,$namespace,$model,$comments);
                    }
                } else {
                    die("No classname method\n");
                }
            }
        }
        return $this;
    }
    
    /**
     * Scans a controller file for any events and registers them
     * 
     * @param string $path
     * @param string $namespace
     */
    public function controller($path=null,$namespace=false) {
        if ($xml = (is_string($path)) ? (file_exists($path) ? simplexml_load_file($path) : false) : (($path instanceof \SimpleXMLElement) ? $path : false)) {
            $orm = $this->event_orm ? $this->event_orm : $this->event_orm = Humble::entity('paradigm/events');
            $namespace = ($namespace) ? $namespace : ($this->getNamespace() ? $this->getNamespace() : null);
            foreach ($xml as  $nodes) {
                foreach ($nodes as $node => $elements) {
                    $attributes = $elements->attributes();
                    if (isset($attributes['event']) && $attributes['event']) {
                        $orm->reset()->setNamespace($namespace)->setEvent($attributes['event'])->setEventTypeId(HUMBLE_ACTION_EVENT)->setComment(isset($attributes['comment']) ? $attributes['comment'] : '')->save();
                    }
                }
            }
        }
    }
}