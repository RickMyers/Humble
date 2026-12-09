<?php
namespace Code\Framework\Humble\Helpers;
/**
 * 
    __                    
   /   _  _ |_ _ _ || _ _ 
   \__(_)| )|_| (_)||(-|  

    __                    
   /   _  _  _ .| _ _     
   \__(_)||||_)||(-|      
            |             

   Compiles an XML file into a controller program
   
   Part of the Humble Project.
 * 
 * 
 */
class Compiler extends Directory
{
    private $xml            = null;
    private $source         = null;
    private $destination    = null;
    private $includes       = null;
    private $helper         = null;
    private $actionId       = null;
    private $elements       = [];
    private $parameters     = [];
    private $namespace      = null;
    private $component      = null;
    private $arguments      = [];
    private $response       = false;
    private $blocking       = true;
    protected $_db          = null;
    private $tabs           = 0;
    private $tabstr         = "";
    private $trueish        = [
        'Y' => true,
        'TRUE' => true,
        'ON' => true,
        'YES' => true,
        '1' => true,
        1 => true
    ];

    /**
     *
     */
    public function __construct()   {
        parent::__construct();
        $this->_db    = \Humble::connection($this);
        $this->helper = \Humble::helper('humble/data');
    }

    /**
     *
     * @return system
     */
    public function className()   {
        return __CLASS__;
    }

    /**
     * This just initializes some registers when going from one action to another in a controller
     */
    private function resetParameters() {
        $this->parameters['$_GET']    = [];
        $this->parameters['$_POST']   = [];
        $this->parameters['$_PUT']    = [];
        $this->arguments              = [];
    }

    /**
     * A quick function to determine if a trueish [Y,YES,TRUE,ON,1] value was passed
     * 
     * @param type $value
     * @return type
     */
    private function trueish($value=false) {
        return isset($this->trueish[(string)strtoupper($value)]);
    }
    
    /**
     * A global flag manager for whether the action(s) have access to the response object 
     * 
     * @param type $value
     * @return type
     */
    private function response($value=null) {
        if ($value === null) {
            return $this->response;
        } else {
            $this->response = $value;
        }
        return $this;
    }
    
    /**
     * A global flag manager for whether the action(s) are blocking on session or not
     * 
     * @param type $value
     * @return type
     */
    private function blocking($value=null) {
        if ($value===null) {
            return $this->blocking;
        } else {
            $this->blocking = $value;
        }
        return $this;
    }
    
    /**
     * Provides the structured indentation.  Keeps track of the current number of tabs being used
     * 
     * @param type $num
     * @return type
     */
    private function tabs($num=false) {
        if ($num!==false) {
            $this->tabs     = $this->tabs + $num;
            $this->tabstr   = str_pad('',$this->tabs,"\t");
        }
        return $this->tabstr;
    }

    /**
     * Checks to see that the required sections for the requested templater exist
     * 
     * @param type $templater
     */
    private function verifyIncludesExist($templater)   {
        $includes                       = [];
        $includeErrors                  = [];
        $includes['banner']             = 'Code/Framework/Humble/lib/Common/banner.php';
        $includes['common_header']      = 'Code/Framework/Humble/lib/Common/header.php';
        $includes['templater_header']   = 'Code/Framework/Humble/lib/Templaters/'.$templater.'/header.php';
        $includes['common_body']        = 'Code/Framework/Humble/lib/Common/body.php';
        $includes['templater_footer']   = 'Code/Framework/Humble/lib/Templaters/'.$templater.'/footer.php';
        $includes['common_footer']      = 'Code/Framework/Humble/lib/Common/footer.php';
        foreach ($includes as $type => $include) {
            if (file_exists($include)) {
                $includes[$type] = file_get_contents($include);
            } else {
                $includeErrors[$type] = '[FileNotFound] '.$include;
            }
        }
        if (count($includeErrors)>0) {
            print_r($includeErrors);
            die("\n\nAborting compilation due to missing includes\n");
        }
        $this->includes                 = $includes;
    }

    /**
     * If certain tokens were passed in, this will swap the token to the value of the token
     * 
     * @param type $default
     * @return string
     */
    private function processDefault($default='',$format=false) {
        if (($default)) {
            switch (str_replace(["'",'"'],["",""],strtoupper($default))) {
                case 'UNIQUEID' :
                    $default = '"'.$this->_uniqueId(true).'"';
                    break;
                case 'NOW'       :
                case 'DATETIME'  :
                case 'TIMESTAMP' :
                    $default = 'date(\Environment::getTimestampFormat())';
                    break;
                case 'TIME' :
                    $default = 'date(\Environment::getTimeFormat())';
                    break;
                case 'DATESTAMP':
                case 'DATE' :
                    $default = '.date(\Environment::getDateFormat()).';
                    break;
                case 'CURRENTYEAR':
                    $default = 'date("Y")';
                    break;
                case 'CURRENTMONTH':
                    $default = 'date("m")';
                    break;
                case 'CURRENTDAY':
                    $default = 'date("d")';
                    break;
                case 'CURRENTDAYOFWEEK':
                    $default = 'date("D")';
                    break;
                case 'TRUE' :
                    $default = true;
                    break;
                case 'FALSE' :
                    $default = false;
                    break;
                default:
                    break;
            }
        }
        return $default;
    }
    
    /**
     * For parameter handling, punch out the code for required exception handling
     * 
     * @param type $required
     * @param type $source
     * @param type $field
     */
    private function processRequired($required,$source,$field) {
        $required   = ($required) ? ($required==='true' ? true : false) : false;
        if ($required) {
            print($this->tabs().'if (!isset('.$source."['".$field."'".'])) { throw new \Exceptions\ValidationRequiredException("A value has not been set for the variable <i style=\'color: red\'>'.$field.'</i>",12); }'."\n");
        }
    }
    
    /**
     * So you what something formatted? 
     * 
     * @param type $format
     * @param type $source
     * @param type $field
     * @param type $required
     * @param type $default
     */
    private function processFormat($format,$source,$field,$required=false,$default=false) {
        if ($default && !$required && ($default !== '"now"')) {
            print($this->tabs().'if (!isset('.$source.'["'.$field.'"])) {'."\n");
            print($this->tabs().$source.'["'.$field.'"] = addslashes('.$default.');'."\n");
            print($this->tabs()."}\n");
        }
        switch (strtolower($format)) {
            case "datestamp":
            case "date" :
                print($this->tabs().'if (isset('.$source.'["'.$field.'"]) && ('.$source.'["'.$field.'"])) {'."\n");
                print($this->tabs(1).$source.'["'.$field.'"] = \Environment::formatDate('.$source.'["'.$field.'"]'.');'."\n");
                print($this->tabs(-1)."}\n");
                break;
            case "datetime"  : 
            case "timestamp" :
                print($this->tabs().'if (isset('.$source.'["'.$field.'"]) && ('.$source.'["'.$field.'"])) {'."\n");
                print($this->tabs(1).$source.'["'.$field.'"] = \Environment::formatTimestamp('.$source.'["'.$field.'"]'.');'."\n");
                print($this->tabs(-1)."}\n");
                break;
            case "time" :
                print($this->tabs().'if (isset('.$source.'["'.$field.'"]) && ('.$source.'["'.$field.'"])) {'."\n");
                print($this->tabs(1).$source.'["'.$field.'"] = \Environment::formatTime('.$source.'["'.$field.'"]'.');'."\n");
                print($this->tabs(-1)."}\n");
                break;
            case "password" :
                print($this->tabs().'if (isset('.$source.'["'.$field.'"]) && ('.$source.'["'.$field.'"])) {'."\n");
                print($this->tabs(1).$source.'["'.$field.'"] = MD5('.$source.'["'.$field.'"]'.');'."\n");
                print($this->tabs(-1)."}\n");
                break;
            case "encrypt":
            case "crypt" :
                //need to think this through with a salt and all that
                print($this->tabs().'if (isset('.$source.'["'.$field.'"]) && ('.$source.'["'.$field.'"])) {'."\n");
                print($this->tabs(1).$source.'["'.$field.'"] = openssl_encrypt('.$source.'["'.$field.'"]'.',"aes-128-ctr",Environment::application("serial_number"),0,$currentModel->iv());'."\n");
                print($this->tabs(-1)."}\n");
                break;
            case "json" :
                print('if (isset('.$source.'["'.$field.'"]) && ('.$source.'["'.$field.'"])) {'."\n");
                print($this->tabs(1).$source.'["'.$field.'"] = json_decode('.$source.'["'.$field.'"]'.',true);'."\n");
                print($this->tabs(-1)."}\n");
                break;
            default     :
                break;
        }
    }
    
    /**
     * Who knew you could do all this to simple parameter passing/handling?
     * 
     * @param type $parameter
     * @throws \Exceptions\ControllerParameterException
     */
    private function processParameter($parameter)  {
        $node       = $this->elements[count($this->elements)-1];
        $custom     = false;
        $isFile     = false;
        $func       = false;
        $cast       = '';
        $source     = '$_REQUEST';
        $field      = (isset($parameter['value']) ? (string)$parameter['value'] : (string)$parameter['name']);        
        switch (strtoupper($parameter['source'])) {
            case    "GET"       :   $source = '$_GET';
                                    break;
            case    "POST"      :   $source = '$_POST';
                                    break;
            case    "FILE"      :   $source = '$_FILES';
                                    $isFile = true;
                                    break;
            case    "REQUEST"   :   $source = '$_REQUEST';
                                    break;
            case    "SERVER"    :   $source = '$_SERVER';
                                    break;
            case    "SESSION"   :   $source = '$_SESSION';
                                    break;
            case    "CLASS"     :   $source = 'CLASS';
                                    break;
            case    "MODEL"     :
            case    "MODELS"    :
            case    "ASSIGN"    :   $source = '$models';
                                    break;                                
            case    "PUT"       :
            case    "STREAM"    :   $source = '$_REQUEST';
                                    print("\n".$this->tabs().'$_REQUEST["'.(string)$parameter['name'] .'"] = (string)file_get_contents("php://input");'."\n");
                                    break;
            case    "JSON"      :   $source = '$_JSON';
                                    break;
            case    "LOCAL"     :   $source = '$_REQUEST';
                                    print("\n".$this->tabs().'$_REQUEST["'.(string)$parameter['name'] .'"] = $'.$field.";\n");
                                    break;
            case    "CONSTANT"  :   
            case    "CONSTANTS" :   $source = '$_REQUEST';
                                    print("\n".$this->tabs().'$_REQUEST["'.(string)$parameter['name'] .'"] = constant("'.$field.'");'."\n");
                                    $field  = isset($parameter['name']) ? (string)$parameter['name'] : $field;
                                    break;
            default             :   $source = '$models';
                                    $custom = true;
                                    break;
        }
        if (!isset($this->arguments[$source])) {
            $this->arguments[$source] = [];
        }
        $this->arguments[$source][$field] = (string)$parameter['name'];
        $format     = isset($parameter['format'])   ? strtolower((string)$parameter['format']) : false;
        $minlength  = isset($parameter['min'])      ? (int)$parameter['min'] : false;
        $maxlength  = isset($parameter['max'])      ? (int)$parameter['max'] : false;
        $default    = $this->processDefault((isset($parameter['default']) ? (($parameter['default'] != '') ? '"'.$parameter['default'].'"' : 'null') : 'null'),$format);
        $timestamp  = $datestamp = $time = false;        
/*        if ($default && (strtolower($default) == '"now"') && ($format)) {
            $timestamp = ($format   == 'timestamp') ? 1 : 0;
            $datestamp = (($format  == 'date') || ($format == "datestamp")) ? 1 : 0;
            $time      = ($format   == 'time') ? 1 : 0;
        }*/
        $required   = (isset($parameter['required']) ? strtolower((string)$parameter['required']) : false);
        $this->processRequired($required,$source,$field);
        $optional   = (isset($parameter['optional']) && ($parameter['name']!=='*') ? strtolower((string)$parameter['optional']) : false);
        $optional   = ($optional) ? ($optional==='true' ? true : false) : false;
        $trim       = (isset($parameter['trim'])    ? strtolower((string)$parameter['trim']) : false);
        $upper      = (isset($parameter['upper'])   ? strtolower((string)$parameter['upper']) : false);
        $lower      = (isset($parameter['lower'])   ? strtolower((string)$parameter['lower']) : false);
        $escape     = (isset($parameter['escape'])  ? strtolower((string)$parameter['escape']) : false);
        $encode     = (isset($parameter['encode'])  ? strtolower((string)$parameter['encode']) : false);
        $decode     = (isset($parameter['decode'])  ? strtolower((string)$parameter['decode']) : false);
        $range      = (isset($parameter['range']))  ? (string)$parameter['range'] : false;
        $unescape   = (isset($parameter['unescape'])? strtolower((string)$parameter['unescape']) : false);
        $constant   = (isset($parameter['constant']));
        $type       = (isset($parameter['type']) ? strtolower((string)$parameter['type']) : false);
        if ($type) {
            switch ($type) {
                case "integer"  :
                case "int"      :   $func       = "isInteger";
                                    $typeError  = 'Not an integer';
                                    break;
                case "float"    :   $func       = "isFloat";
                                    $typeError  = 'Not a floating point number';
                                    break;
                case "numeric"  :   $func       = "ctype_digit";
                                    $typeError  = 'Not numeric';
                                    break;
                case "string"   :   $func       = "ctype_alnum";
                                    $typeError  = 'Not alphanumeric';
                                    break;
                case "boolean"  :   $func       = "isBoolean";
                                    $typeError  = 'Not boolean';
                                    break;
                case "alphanumeric":
                case "alpha"    :   $func       = "ctype_alpha";
                                    $typeError  = 'Not alphabetic';
                                    break;
                case "email"    :
                                    break;
                case "ssn"      :
                                    break;
                case "phone"    :
                                    break;
                case "hexadecimal":
                case "hex"      :
                    break;
                case "octal"    :
                case "oct"      :
                    break;
                default         :   $func = false;
                                    break;
            }
        }
        if ($func) {
            print($this->tabs().'if (isset($_REQUEST[\''.$field.'\']) && !'.$func.'('.$cast.$source."['".$field."'".'])) { throw new \Exceptions\ValidationDatatypeException("The value in the variable <i style=\'color: red\'>'.$field.'</i> is of an incorrect format ['.$typeError.']",10); }'."\n");
        }
        if (($minlength !== false) && $minlength) {
            print($this->tabs().'if (strlen('.$source."['".$field."'".']) < '.$minlength.') { throw new \Exceptions\ValidationDatatypeException("The value in the variable <i style=\'color: red\'>'.$field.'</i> is less than the minimum length ['.$minlength.']",10); }'."\n");
        }
        if (($maxlength)) {
            print($this->tabs().'if (strlen('.$source."['".$field."'".']) > '.$maxlength.') { throw new \Exceptions\ValidationDatatypeException("The value in the variable <i style=\'color: red\'>'.$field.'</i> is greater than the maximum length ['.$maxlength.']",10); }'."\n");
        }
        if ($optional) {
            print($this->tabs().'if (isset('.$source.'["'.$field.'"])) {'."\n");
            $this->tabs(1);
        }

        if ($timestamp) {
            print($this->tabs().$source.'["'.$field.'"] = date(\'Y-m-d H:i:s\'); '."\n");
        } else if ($datestamp) {
            print($this->tabs().$source.'["'.$field.'"] = date(\'Y-m-d\'); '."\n");
        } else if ($time) {
            print($this->tabs().$source.'["'.$field.'"] = date(\'H:i:s\'); '."\n");
        }
        if ($format) {
            $this->processFormat($format,$source,$field,$required,$default);
        }
        if (($source == '$_GET') || ($source == '$_POST')) {
            $this->parameters[$source][] = $field;
        }
        if ( ($default === true) || ($default === false)) {
            $default = ($default) ? 'true' : 'false';
        }
        if ((string)$parameter['name'] === '*') {
            print('
                                $exc = [];
                                if (\''.$source.'\' === \'$_REQUEST\') {
                                    $exc = ["humble_framework_namespace"=>true,"humble_framework_action"=>true,"humble_framework_controller"=>true];
                                }
                                foreach ('.$source.' as $name => $value) {
                                    if (isset($exc[$name])) {
                                       continue;
                                    }'."\n");
            if ($upper) {
                print($this->tabs().'$value = strtoupper($value);'."\n");
            } else if ($lower) {
                print($this->tabs().'$value = strtolower($value);'."\n");
            }
            if ($escape) {
                print($this->tabs().'$value = htmlspecialchars($value);'."\n");
            } else if ($unescape) {
                print($this->tabs().'$value = htmlspecialchars_decode($value);'."\n");
            }
            if ($encode) {
                print($this->tabs().'$value = base64_encode($value);'."\n");
            } else if ($decode) {
                print($this->tabs().'$value = base64_decode($value);'."\n");
            }
            if ($trim) {
                print($this->tabs().'$value = trim($value);'."\n");
            }
            print($this->tabs().$source.'["'.$field.'"] = $value;'."\n");       //if modified...
            print($this->tabs().'$method = "set".underscoreToCamelCase($name,true);'."\n");
            print($this->tabs().'$'.$node['id'].'->$method($value);'."\n");
            print($this->tabs(-1).'}'."\n");
        } else if ((string)$parameter['name']=='_id') {
            //Special processing for mongo ID field
            print($this->tabs().'$'.$node['id'].'->set_id'."(new \MongoDB\BSON\ObjectID(isset(".$source.'["'.$field.'"]'.") ? ".$source.'["'.$field.'"]'." : ".$default."));\n");
        } else {
            if ($isFile) {
                 print($this->tabs().'$'.$node['id'].'->set'.$this->underscoreToCamelCase($parameter['name'],true)."( isset(".$source.'["'.$field.'"]'.") ? array('name'=>".$source."['".$field."']['name'],'path'=>".$source."['".$field."']['tmp_name']) : ".$default.");\n");
            } else if ($source == "CLASS") {
                if (isset($parameter['method']) && isset($parameter['id'])) {
                    print($this->tabs().'$'.$node['id'].'->set'.$this->underscoreToCamelCase($parameter['name'],true)."($".$parameter['id']."->".$parameter['method']."());\n");
                } else {
                    ob_end_clean();
                    throw new \Exceptions\ControllerParameterException("The parameter <i style=\'color: red\'>'".$parameter['name']."'</i> of object <i style=\'color: red\'>'".$node['id']."'</i> is misconfigured or missing required values.  Please refer to documentation to correct this.",16);
                }
            } else if ($custom) {
                print($this->tabs().'$'.$node['id'].'->set'.$this->underscoreToCamelCase($parameter['name'],true)."( isset(".$source.'["'.$field.'"]'.") ? ".$source.'["'.$field.'"]'." : ".$default.");\n");
            } else {
                if ($upper) {
                    print($this->tabs().$source.'["'.$field.'"] = strtoupper('.$source.'["'.$field.'"]);'."\n");    
                } else if ($lower) {
                    print($this->tabs().$source.'["'.$field.'"] = strtolower('.$source.'["'.$field.'"]);'."\n");
                }
                if ($escape) {
                    print($this->tabs().$source.'["'.$field.'"] = htmlspecialchars('.$source.'["'.$field.'"]);'."\n");    
                } else if ($unescape) {
                    print($this->tabs().$source.'["'.$field.'"] = htmlspecialchars_decode('.$source.'["'.$field.'"]);'."\n");
                }   
                if ($constant) {
                    print($this->tabs().$source.'["'.$field.'"] = defined('.$source.'["'.$field.'"]) ? constant('.$source.'["'.$field.'"]) : null;'."\n");
                }                
                if ($trim) {
                    print($this->tabs().$source.'["'.$field.'"] = trim('.$source.'["'.$field.'"]);'."\n");
                }
                print($this->tabs().'$'.$node['id'].'->set'.$this->underscoreToCamelCase($parameter['name'],true)."( isset(".$source.'["'.$field.'"]'.") ? ".$source.'["'.$field.'"]'." : ".$default.");\n");
            }
        }
        if ($range) {
            print($this->tabs().'if (!(\Validator::range('.$source."['".$field."'".'],"'.$range.'"))) { throw new \Exceptions\ValidationDatatypeException("The value in the variable <i style=\'color: red\'>'.$field.'</i> is outside the range ['.$range.']",10); }'."\n");
        }        
        if (isset($parameter["store"]) && ($this->trueish($parameter['store']))) {
            if ($custom) {
                print($this->tabs().'$_SESSION["'.$parameter['name'].'"] = isset('.$source.'["'.$parameter['value'].'"]) ? '.$source.'["'.$parameter['value'].'"] : '.$default.';'."\n");
            } else {
                print($this->tabs().'$_SESSION["'.$parameter['name'].'"] = isset('.$source.'["'.$field.'"]) ? '.$source.'["'.$field.'"] : '.$default.';'."\n");
            }
        }
        if ($optional) {
            print($this->tabs(-1)."}\n");
        }
    }

    /**
     * Process Logical Model options
     * 
     * @param string $node
     */
    private function processModel($node) {
        if (!isset($node['id'])) {
            $node['id'] = 'E_'.$this->_uniqueId();
        }
        if (isset($node['use'])) {
            print($this->tabs().'$currentModel = $'.$node['id'].' = $models["'.$node['use'].'"];'."\n");
        } else {
            $node['namespace'] = $node['namespace'] ?? \Environment::namespace();
            $namespace = (strtolower($node['namespace'])==='inherit') ? "\".Humble::_namespace().\"" : ((strtolower($node['namespace'])==='default') ? "\".Environment::namespace().\"" : $node['namespace'] );
            print($this->tabs().'$currentModel = $'.$node['id'].' = $models["'.$node['id'].'"] = \Humble::model("'.$namespace.'/'.$node['class'].'");'."\n");
        }
        array_push($this->elements,$node);
        foreach ($node as $tag => $newNode) {
            $this->processNode($tag,$newNode);
        }
        $x = array_pop($this->elements);
        if (isset($node['method'])) {
            $assign_str = '';
            $argument   = '';
            $arg_str    = '';
            $var_str    = '';
            if (isset($node['assign'])) {
                $assign_str = '$'."models['".$node['assign']."'] = ".'$'.$node['assign'].' = ';
            }            
            if (isset($node['argument'])) {
                $arg_str   = "'".$node['argument']."'";
            }
            if (isset($node['var'])) {
                $var_str = '$_REQUEST'."['".$node['var']."']";
            }
            $argument        = $arg_str ? $arg_str : ($var_str ? $var_str : ''); 
            if ((isset($node['response']) && ($this->trueish($node['response']))) || (($this->response()) && !(isset($node['response']) && (!$this->trueish($node['response']))))) {
                if (isset($node['wrapper'])) {
                    print($this->tabs().'Humble::response('.$assign_str.$node['wrapper'].'($'.$node['id'].'->'.$node['method'].'('.$argument.')));'."\n");
                } else {
                    print($this->tabs().'Humble::response('.$assign_str.'$'.$node['id'].'->'.$node['method'].'('.$argument.'));'."\n");
                }
            } else {
                if (isset($node['wrapper'])) {
                    print($this->tabs().$assign_str.$node['wrapper'].'($'.$node['id'].'->'.$node['method'].'('.$argument.'));'."\n");
                } else {
                    print($this->tabs().$assign_str.'$'.$node['id'].'->'.$node['method'].'('.$argument.');'."\n");
                }
            }
        }
    }

    /**
     * Process the rarely accessed collection/mongodb options
     * 
     * @param string $node
     */
    private function processMongo($node) {
        $collection = (isset($node['class']) ? $node['class'] : (isset($node['collection']) ? $node['collection'] : "" ));
       /* if ($collection) {
            $collection = "/".$collection;
        }*/
        $node['namespace'] = $node['namespace'] ?? \Environment::namespace();
        $namespace = (strtolower($node['namespace'])==='inherit') ? "\".Humble::_namespace().\"" : ((strtolower($node['namespace'])==='default') ? "\".Environment::namespace().\"" : $node['namespace'] );
        print($this->tabs().'$'.$node['id'].' = $models["'.$node['id'].'"] = \Humble::collection("'.$namespace.'/'.$collection.'");'."\n");
        //maybe select the collection here, either use 'class=""' or 'collection=""'
        array_push($this->elements,$node);
        foreach ($node as $tag => $newNode) {
            $this->processNode($tag,$newNode);
        }
        $x = array_pop($this->elements);
        if (isset($node['method'])) {
            if ((isset($node['response']) && ($this->trueish($node['response']))) || (($this->response()) && !(isset($node['response']) && (!$this->trueish($node['response']))))) {
                if (isset($node['wrapper'])) {
                    print($this->tabs().'Humble::response('.$node['wrapper'].'($'.$node['id'].'->'.$node['method'].'()));'."\n");
                } else {
                    print($this->tabs().'Humble::response($'.$node['id'].'->'.$node['method'].'());'."\n");
                }
            } else {
                if (isset($node['wrapper'])) {
                    print($this->tabs().$node['wrapper'].'($'.$node['id'].'->'.$node['method'].'());'."\n");
                } else {
                    print($this->tabs().'$'.$node['id'].'->'.$node['method'].'();'."\n");
                }
            }
        }
    }

    /**
     * We are going to translate JSON input into the super global variables
     * 
     * @param object $node
     */
    private function handleJSONRequest($node=[]) {
        $target = isset($node['method']) && (strtoupper($node['method'])=='GET') ? '$_GET' : '$_POST'; 
        print($this->tabs().'$data = json_decode((string)file_get_contents("php://input"));'."\n");
        print($this->tabs().'foreach ($data as $field => $value) {'."\n");
        print($this->tabs(1).$target.'[$field]= $_REQUEST[$field] = $value;'."\n");
        print($this->tabs(-1).'}'."\n");
        return $this;
    }
    
    /**
     * A transformer is something that is going to convert the iterator into another format, like CSV, XML, etc
     * 
     * @param object $node
     * @param type $method_str
     * @return string
     */
    private function processTransformer($node,$method_str='') {
        switch (strtoupper($node['transformer'])) {
            case "CSV" :
                $method_str = 'Humble::toCSV('.$method_str.')';
                break;
            case "PDF" :
                //someday
                break;
            case "XML" :
                $method_str = 'Humble::toXML('.$method_str.')';
                break;
            case "HTML" :
                $method_str = 'Humble::toHTML('.$method_str.')';
                break;
            default :
                break;
        }
        return $method_str;
    }
    
    /**
     * My God, what have I done here?
     * 
     * @param string $node
     */
    private function processEntity($node) {
  
        $node['namespace'] = $node['namespace'] ?? \Environment::namespace();
        $namespace = (strtolower($node['namespace'])==='inherit') ? "\".Humble::_namespace().\"" : ((strtolower($node['namespace'])==='default') ? "\".Environment::namespace().\"" : $node['namespace'] );

        if (!isset($node['id'])) {
            $node['id'] = 'E_'.$this->_uniqueId();
        }
        print($this->tabs().'$currentModel = $'.$node['id'].' = $models["'.$node['id'].'"] = \Humble::entity("'.$namespace.'/'.$node['class'].'");'."\n");
        if ($resource = $node['resource'] ?? false) {
            print($this->tabs().'$'.$node['id'].'->_resource("'.$node['resource'].'");'."\n");
        }        
        if (isset($node['json']) && $this->trueish($node['json'])) {
            print($this->tabs().'$currentModel->_json(true);'."\n");
        }
        if (isset($node['xref'])) {
            print($this->tabs().'$'.$node['id'].'->xref("'.$node['xref'].'");'."\n");
        }
        if (isset($node['exclude'])) {
            print($this->tabs().'$'.$node['id'].'->exclude("'.$node['exclude'].'");'."\n");
        }        
        if (isset($node['page'])) {
            print($this->tabs().'$'.$node['id'].'->page(null);'."\n");  //essentially, you first make sure that pagination is turned off by passing a null
            print($this->tabs().'if (isset($_REQUEST["'.$node['page'].'"])) {'."\n");  //then you look to see if it is turned on
            print($this->tabs(1).'$'.$node['id'].'->page($_REQUEST["'.$node['page'].'"]);'."\n");  //and then you set the corresponding variable from the request
            print($this->tabs(-1)."}\n");
            if (isset($node['defaultPage'])) {
                print($this->tabs().'if (!isset($_REQUEST["'.$node['page'].'"])) {'."\n");
                print($this->tabs(1).'$'.$node['id'].'->page('.$node['defaultPage'].')'.";\n");
                print($this->tabs(-1)."}\n");
            }
        }
        if (isset($node['cursor'])) {
            print($this->tabs().'if (isset($_REQUEST["'.$node['cursor'].'"])) {'."\n");  //then you look to see if it is turned on
            print($this->tabs(1).'$'.$node['id'].'->cursor($_REQUEST["'.$node['cursor'].'"])'.";\n");            
            print($this->tabs(-1)."}\n");
        }
        if (isset($node['polyglot'])) {
            print($this->tabs().'$'.$node['id'].'->_polyglot('.$node['polyglot'].');'."\n");
        }
        if (isset($node['translation']) && strtoupper($node['translation'])=='TRUE') {
            print($this->tabs().'$'.$node['id'].'->withTranslation(true);'."\n");
        }
        if (isset($node['rows'])) {
            print($this->tabs().'if (!$'.$node['id'].'->rows()) {'."\n");
            print($this->tabs(1).'$'.$node['id'].'->rows(null);'."\n");        //essentially, you first make sure that pagination is turned off by passing a null
            print($this->tabs(-1)."}\n");
            if (isset($node['defaultRows'])) {
                print($this->tabs().'$'.$node['id'].'->rows('.$node['defaultRows'].');'."\n");  //then set the default rows
            }
            print($this->tabs().'if (isset($_REQUEST["'.$node['rows'].'"])) {'."\n");  //then you look to see if the rows value has been passed, and if so, then use that value by assigning the rows
            print($this->tabs(1).'if (intval($_REQUEST["'.$node['rows'].'"])) {'."\n");
            print($this->tabs(1).'$'.$node['id'].'->rows($_REQUEST["'.$node['rows'].'"]);'."\n");  //and then you set the corresponding variable from the request
            print($this->tabs(-1)."}\n");
            print($this->tabs(-1)."}\n");
        }
        if (isset($node['orderby'])) {
            print($this->tabs().'$'.$node['id'].'->orderBy(\''.$node['orderby'].'\');'."\n");
        }
        if (isset($node['logging'])) {
            print($this->tabs().'$'.$node['id'].'->queryLogging('.$this->trueish($node['logging']).');'."\n");
        }

        if (isset($node['distinct']) && (strtolower($node['distinct'])==='true')) {
            print($this->tabs().'$'.$node['id'].'->_distinct(true);'."\n");
        }
        if (isset($node['fields'])) {
            print($this->tabs().'$'.$node['id']."->_fieldList('".$node['fields']."');"."\n");
        }
        if (isset($node['condition']) || isset($node['conditions'])) {
            print($this->tabs().'$'.$node['id']."->condition('".$node['condition']."');"."\n");
        }
        if (isset($node['conditionvar']) || isset($node['conditionsvar'])) {
            print($this->tabs().'if (isset($_REQUEST["'.$node['conditionvar'].'"]) && $_REQUEST["'.$node['conditionvar'].'"]) {'."\n");
                print($this->tabs(1).'$'.$node['id'].'->condition(htmlspecialchars_decode($_REQUEST["'.$node['conditionvar'].'"]));'."\n");
                print($this->tabs().'unset($_REQUEST["'.$node['conditionvar'].'"]);'."\n");
                print($this->tabs().'unset($_POST["'.$node['conditionvar'].'"]);'."\n");
                print($this->tabs().'unset($_GET["'.$node['conditionvar'].'"]);'."\n");
                print($this->tabs().'unset($_PUT["'.$node['conditionvar'].'"]);'."\n");
            print($this->tabs(-1)."}\n");
        }
        array_push($this->elements,$node);
        foreach ($node as $tag => $newNode) {
            $this->processNode($tag,$newNode);
        }
        $x = array_pop($this->elements);
        if (isset($node['retain']) && strtolower($node['retain'])=='true') {
            print($this->tabs().'$'.$node['id'].'->_retain();'."\n");
        }
        if (isset($node['method']) || $resource) {
            $arglist = '';
            if (isset($node['argument']) || isset($node['arguments'])) {
                $list = (isset($node['arguments'])) ? $node['arguments'] : $node['argument'];
                foreach ($explode(',',$list) as $arg) {
                    if (is_numeric($arg) || (strtolower($arg)=='true') || (strtolower($arg)=='false')) {
                        $arglist = (($arglist) ? ',':'').$arg;
                    } else if (false) {
                        //@TODO: argument is in the models array
                    } else {
                        //pull from the $_REQUEST
                        $arglist = (($arglist) ? ',':'').'$_REQUEST['."'".$arg."']";
                    }
                }
            }
            $norm_str   = ''; 
            $assign_str = ''; 
            $method_str = ($resource) ? '$'.$node['id'].'->_manageSQLResource("'.$node['namespace'].'")' : '$'.$node['id'].'->'.$node['method'].'('.$arglist.')';
            if (isset($node['assign'])) {
                $assign_str = '$'."models['".$node['assign']."'] = ".'$'.$node['assign'].' = ';
            }
            if (isset($node['normalize']) && ($this->trueish($node['normalize']))) {
                print($this->tabs().'$'.$node['id'].'->_normalize(true)'.";\n");
            }            
            if (isset($node['wrapper'])) {
                $method_str = $node['wrapper'].'('.$method_str.')';
            }
            if (isset($node['transformer'])) {
                $method_str = $this->processTransformer($node,$method_str);
            }
            if ((isset($node['response']) && ($this->trueish($node['response']))) || (($this->response()) && !(isset($node['response']) && (!$this->trueish($node['response']))))) {
                $method_str = 'Humble::response('.$method_str.')';
            }
            print($this->tabs().$assign_str.$method_str.";\n");
        }
    }

    private function processBroker($node) {
        
    }
    
    /**
     * Process the various output (direct response) options
     * 
     * @param string $node
     */
    private function processOutput($node) {
        //add encrypt/decrypt, id/method, assign and format options
        if (isset($node['text'])) {
            print($this->tabs()."Humble::response(\"".addslashes($node['text'])."\");\n");
        }
        if (isset($node['request'])) {
            print($this->tabs().'Humble::response($_REQUEST["'.$node['request'].'"]);'."\n");
        }   
        if (isset($node['var'])) {
            print($this->tabs().'Humble::response($models["'.$node['var'].'"]);'."\n");
        }   
        /*Must determine if var is present and then reply it back
         * if (isset($node['var'])) {
            print($this->tabs()."Humble::response(\"".addslashes($node['text'])."\");\n");
        } */       
    }
    
    /**
     * Process options for helper classes
     * 
     * @param string $node
     */
    private function processHelper($node) {
        if (!isset($node['id'])) {
            $node['id'] = 'E_'.$this->_uniqueId();
        }
        $node['namespace'] = $node['namespace'] ?? \Environment::namespace();
        $namespace = (strtolower($node['namespace'])==='inherit') ? "\".Humble::_namespace().\"" : ((strtolower($node['namespace'])==='default') ? "\".Environment::namespace().\"" : $node['namespace'] );
        print($this->tabs().'$currentModel = $'.$node['id'].' = $models["'.$node['id'].'"] = \Humble::helper("'.$namespace.'/'.$node['class'].'");'."\n");
        array_push($this->elements,$node);
        foreach ($node as $tag => $newNode) {
            $this->processNode($tag,$newNode);
        }
        array_pop($this->elements);
        if (isset($node['method'])) {
            $assign_str = '';
            if (isset($node['assign'])) {
                $assign_str = '$'."models['".$node['assign']."'] = ".'$'.$node['assign'].' = ';
            }            
            if ((isset($node['response']) && ($this->trueish($node['response']))) || (($this->response()) && !(isset($node['response']) && (!$this->trueish($node['response']))))) {
                if (isset($node['wrapper'])) {
                    print($this->tabs().'Humble::response('.$assign_str.$node['wrapper'].'($'.$node['id'].'->'.$node['method'].'()));'."\n");
                } else {
                    print($this->tabs().'Humble::response('.$assign_str.'$'.$node['id'].'->'.$node['method'].'());'."\n");
                }
            } else {
                if (isset($node['wrapper'])) {
                    print($this->tabs().$assign_str.$node['wrapper'].'($'.$node['id'].'->'.$node['method'].'());'."\n");
                } else {
                    print($this->tabs().$assign_str.'$'.$node['id'].'->'.$node['method'].'();'."\n");
                }
            }            
        }
    }

    /**
     * Mainly used for APIs... process the access control options
     * 
     * @param string $node
     */
    private function processAccessControl($node) {
        if (!isset($node['id'])) {
            $node['id'] = 'E_'.$this->_uniqueId();
        }
        $node['namespace'] = $node['namespace'] ?? \Environment::namespace();
        $namespace = (strtolower($node['namespace'])==='inherit') ? "\".Humble::_namespace().\"" : ((strtolower($node['namespace'])==='default') ? "\".Environment::namespace().\"" : $node['namespace'] );
        print($this->tabs().'$currentModel = $'.$node['id'].' = $models["'.$node['id'].'"] = \Humble::model("'.$namespace.'/'.$node['class'].'");'."\n");
        array_push($this->elements,$node);
        foreach ($node as $tag => $newNode) {
            $this->processNode($tag,$newNode);
        }
        array_pop($this->elements);
        if (isset($node['method'])) {
            print($this->tabs().'if (!$'.$node['id'].'->'.$node['method'].'()) {'."\n");
            print($this->tabs(1)."\HumbleException::standard(new Exception('Access Denied',16),'Not Authorized','authorization');\n");
            print($this->tabs().'die();'."\n");
            print($this->tabs(-1).'}'."\n");
        }
    }
    
    /**
     * 
     * @param string $node
     */
    private function processView($node) {
        if (!isset($node['name']) || $node['name']=='') {
            print($this->tabs().'$skipView = true;'."\n");
        } else {
            print($this->tabs().'$view'." = '".$node['name']."';\n");
        }
    }

    /**
     * 
     * @param string $node
     */
    private function processViews($node) {
        print($this->tabs().'$views['.(isset($node['order']) ? $node['order'] : '').']'." = '".$node['name']."';\n");
    }

    /**
     *
     * @param object $node
     */
    private function processChain($node) {
        //nop
        foreach($node as $nIdx => $action) {
            $this->processNode($nIdx,$action);
        }

    }

    /**
     * 
     * @param object $node
     */
    private function processHeader($node) {
        $name   = (isset($node['name']))    ? $node['name']  : false;
        $value  = (isset($node['value']))   ? $node['value'] : false;
        if ($name && $value) {
            print($this->tabs().'header("'.$name.': '.$value.'");'."\n");
        }
    }
    
    /**
     * Adds the ability to directly interact with the caching mechanism through the controller XML
     * 
     * @param object $node
     */
    private function processCache($node) {
        $assign     = (isset($node['assign']))  ? $node['assign']  : false;
        $var        = (isset($node['var']))     ? $node['var']     : false;
        $value      = (isset($node['value']))   ? $node['value']   : false;
        $const      = (isset($node['const']))   ? $node['const']   : false;
        $default    = (isset($node['default'])) ? $node['default'] : false;
        if (isset($node['set'])) {
            if ($const) {
                print($this->tabs().'\Humble::cache("'.$node['set'].'","'.$const.'");'."\n");
            } else {
                $source = ($var) ? '$models["'.$var.'"]' : ($value ? '$_REQUEST["'.$value.'"]' : ($default ? "'".$default."'" : '' ));
                print($this->tabs().'\Humble::cache("'.$node['set'].'",'.$source.");\n");
            }
        } else if (isset($node['get'])) {
            if ($assign) {
                print($this->tabs().'$'.$assign.' = ');
            }
            print('$models["'.$assign.'"] = \Humble::cache("'.$node['get'].'");'."\n");
        }
    }
    
    /**
     * Adds the ability to directly interact with the Application/Module flag feature through the controller XML
     * 
     * @TODO: Get the DEFAULT option to work!!!
     * @param object $node
     */
    private function processFlag($node) {
        $assign     = (isset($node['assign']))  ? $node['assign']  : false;
        $value      = (isset($node['value']))   ? $node['value']   : false;
        $cache      = (isset($node['cache']))   ? $this->trueish($node['cache']) : true;
        $default    = (isset($node['default'])) ? $node['default'] : false;
        $namespace  = (isset($node['namespace'])) ? $node['namespace'] : false;
        //If no cache attributed is found, we will by default use the cache, otherwise set according to value in attribute
        if ($cache === false) {
            print($this->tabs().'\Module::cache(false);'."\n");
        }
        if ($namespace) {
            print($this->tabs().'\Module::namespace("'.$node['namespace'].'");'."\n");  
        }
        if ($assign) {
            print($this->tabs().'$'.$assign.' = ');
        }
        if ($namespace) {
            print('$models["'.$assign.'"] = \Module::flag("'.$node['name'].'");'."\n");
        } else {
            print('$models["'.$assign.'"] = \Application::flag("'.$node['name'].'");'."\n");
        }
        if ($default) {
            print($this->tabs().'if ($models["'.$assign.'"] === null) {'."\n");
            print($this->tabs(1).'$models["'.$assign.'"] = "'.$default.'";'."\n");
            print($this->tabs(-1)."}\n");
        }

    }    
    /**
     * Adds the ability to directly query values from the Humble.project file
     * 
     * @param object $node
     */
    private function processProject($node) {
        $assign     = (isset($node['assign']))  ? $node['assign']  : false;
        $var        = (isset($node['var']))     ? $node['var']     : false;
        if ($assign) {
            print($this->tabs().'$'.$assign.' = ');
        }
        print('$models["'.$assign.'"] = \Environment::project("'.$var.'");'."\n");
    }
    
    /**
     * Adds the ability to directly query values from the Humble.project file
     * 
     * @param object $node
     */
    private function processApplication($node) {
        $cache      = (isset($node['cache']))   ? !$this->trueish($node['cache']) : 0;
        $assign     = (isset($node['assign']))  ? $node['assign']  : false;
        $var        = (isset($node['var']))     ? $node['var']     : false;
        $cast       = (isset($node['cast']))    ? $node['cast']     : false;
        if (strpos($var,'.')) {
            $parts = explode('.',$var);
            $var = "['".$parts[0]."'=>'".$parts[1]."']";
        } else {
            $var = "'".$var."'";
        }
        if ($assign) {
            print($this->tabs().'$'.$assign.' = ');
        }
        print('$models["'.$assign.'"] = '.($cast ? '('.$cast.')' : '').'\Environment::application('.$var.','.$cache.');'."\n");
    }    
    
    /**
     * Process daisy chain actions
     * 
     * @param type $action
     */
    private function processChainedAction($action) {
        print($this->tabs().'$chainActions[]'." = '".$action['name']."';\n");
        if (isset($action['controller'])){
            print($this->tabs().'$chainControllers[]'." = '".$action['controller']."';\n");
        } else {
            print($this->tabs().'$chainControllers[]'." = '".$this->controller."';\n");
        }
        if (isset($action['map'])) {
            $fields = explode(',',$action['map']);
            foreach ($fields as $idx => $name) {
                $parts = explode('=',$name);
                if (isset($parts[1])) {
                    print($this->tabs().'$_POST["'.$parts[0].'"]    = $_REQUEST["'.$parts[1].'"];'."\n");
                    print($this->tabs().'$_REQUEST["'.$parts[0].'"]    = $_REQUEST["'.$parts[1].'"];'."\n");
                }
            }
        }
    }

    /**
     * Process the various redirect options
     * 
     * @param object $node
     */
    private function processRedirect($node) {
        $redirect = "";
        print($this->tabs().'if ((session_id() == "") || !isset($_SESSION)) {  session_start();   }'."\n");
        print($this->tabs().'$_SESSION["HUMBLE_REDIRECT_HEADERS"] = headers_list();'."\n");
        if (isset($node['post']) && $node['post']==true) {
            $txt = $this->tabs().'$vars = [];
                        foreach ($_POST as $key => $val) {
                            $vars[$key] = $val;
                        }';
            print($txt."\n");
            if (isset($node['add']) && $node['add']) {
                $txt = '';
                foreach (explode(",",$node['add']) as $key => $val) {
                    $txt .= $this->tabs().'$vars["'.$val.'"] = $'.$val.";\n";
                }
               print($txt."\n");
            }
            print($this->tabs().'$jsonData = json_encode($vars);'."\n");
            $id = $this->_uniqueId();
            print($this->tabs().'$_SESSION["'.$id.'"] = $jsonData;'."\n");
            $delim = (strpos($node['href'],'?')===false) ? "?" : "&";
            $redirect = $delim.'redirect=true&POST='.$id;
        }
        if (isset($node['var'])) {
            $place = '$_REQUEST'."['".$node['var']."']";
            print($this->tabs().'if (!isset($_REQUEST["'.$node['var'].'"])) { throw new \Exceptions\RedirectVariableException("The variable that should contain the redirect URL is not set: <i style=\'color: red\'>'.$node['var'].'</i>",16); }'."\n");
            print($this->tabs().'header("Location: {'.$place.'}'.$redirect.'");'."\n");
        } else {
            print($this->tabs().'header("Location: '.$node['href'].$redirect.'");'."\n");
            
        }
       
        
        /*
        $redirect = "";
        print($this->tabs().'$_SESSION["HUMBLE_REDIRECT_HEADERS"] = headers_list();'."\n");
        if (isset($node['post']) && $node['post']==true) {
            $txt = '    $vars = [];
                        foreach ($_POST as $key => $val) {
                            $vars[$key] = $val;
                        }';
            print($txt."\n");
            print($this->tabs().'$jsonData = json_encode($vars);'."\n");
            $id = $this->_uniqueId();
            print($this->tabs().'$_SESSION["'.$id.'"] = $jsonData;'."\n");
            $delim = (strpos($node['href'],'?')===false) ? "?" : "&";
            $redirect = $delim.'redirect=true&POST='.$id;
        }
        print($this->tabs().'header("Location: '.$node['href'].$redirect.'");'."\n");
         * 
         */
    }

    /**
     * Punches out the code that will throw a user defined exception
     * 
     * @param object $node
     */
    private function processException($node) {
        if (isset($node['message']) && isset($node['code'])) {
            print($this->tabs().'throw new \Exceptions\HumbleException("'.$node['message'].'",'.$node['code'].');'."\n");
        }
    }

    /**
     * Punches out the code that creates a switch statement...
     *
     * @param object $node
     */
    private function processSwitch($node) {
        if (isset($node['id'])) {
            print($this->tabs()."switch ($".$node['id'].'->'.$node['method'].'()'.")\n");
        } else if (isset ($node['var'])) {
            print($this->tabs().'switch ($_REQUEST["'.$node['var'].'"])'."\n");
        }
        print($this->tabs()."{\n");
        foreach ($node as $nIdx => $case) {
            $this->tabs(1);
            $nIdx = strtolower($nIdx);
            $val = '"'.$case["value"].'"';
            if ((strtoupper($case["value"]) == 'TRUE') || strtoupper($case["value"]) == 'FALSE') {
                $val = $case["value"];
            }
            if ($nIdx == "default") {
                print($this->tabs()."default:\n");
            } else if ($nIdx == "case") {
                print($this->tabs()."case\t".$val."\t:\n");
            } else {
                continue;
            }
            foreach ($case as $tag => $newNode) {
                $this->tabs(1);
                $this->processNode($tag,$newNode);
                $this->tabs(-1);
            }
            print ($this->tabs()."break;\n");
            $this->tabs(-1);
        }
        print($this->tabs()."}\n");
    }

    /**
     * Punches out the code for if/then/else statements
     *
     * @param object $nodes
     */
    private function processIf($node) {
        $op = '';$val = '';
        if (isset($node['eq'])) {
            $op = ' == '; $val = $node['eq'];
        } else if (isset($node['lt'])) {
            $op = ' < '; $val = $node['lt'];
        } else if (isset($node['gt'])) {
            $op = ' > '; $val = $node['gt'];
        } else if (isset($node['lte'])) {
            $op = ' <= '; $val = $node['lte'];
        } else if (isset($node['gte'])) {
            $op = ' >= '; $val = $node['gte'];
        } else if (isset($node['seq'])) {
            $op = ' === '; $val = $node['seq'];
        }  else if (isset($node['ne'])) {
            $op = ' != '; $val = $node['ne'];
        }  else if (isset($node['sne'])) {
            $op = ' !== '; $val = $node['sne'];
        }
        if (!((strtoupper($val) === 'TRUE') || (strtoupper($val) === 'FALSE'))) {
            $val = '"'.$val.'"';
        }
        $args   = '';
        if (isset($node['arguments'])) {
            $args = "'".$node['arguments']."'";
        }
        if (isset($node['id'])) {
            print($this->tabs()."if ($".$node['id'].'->'.$node['method'].'('.$args.') '.$op." ".$val.") ");
        } else if (isset($node['var'])) {
            print($this->tabs().'if (isset($_REQUEST["'.$node['var'].'"]) && ($_REQUEST["'.$node['var'].'"] '.$op." ".$val.")) ");
        } else if (isset($node['assign']) || isset($node['model'])) {
            $var = isset($node['assign']) ? $node['assign'] : $node['model'];
            print($this->tabs().'if (isset($models["'.$var.'"]) && ($models["'.$var.'"] '.$op." ".$val.")) ");
        } else if (isset($node['sys'])) {
            switch (strtolower($node['sys'])) {
                case 'files' : 
                    print($this->tabs().'if (count($_FILES) '.$op." ".$val.") ");
                    break;
                default;
                    //@TODO: let them query other super globals and system variables here
                    break;
            }
        }
        foreach ($node as $nIdx => $case) {
            $nIdx = strtolower($nIdx);
            if ($nIdx == "else") {
                print(" else {\n");
                foreach ($case as $tag => $newNode) {
                    $this->tabs(1);
                    $this->processNode($tag,$newNode);
                    $this->tabs(-1);
                }
                print($this->tabs()."} \n");
            } else if ($nIdx == "then") {
                print("{\n");
                foreach ($case as $tag => $newNode) {
                    $this->tabs(1);
                    $this->processNode($tag,$newNode);
                    $this->tabs(-1);
                }
                print($this->tabs()."}");
            }
        }
        print("\n");
    }
/*
 * <resource type="sql" namespace="humble" class="user/identification" file="search" source="post" page="foo" rows="bar" normalize="true" />
 */

    
    private function processJSResource($node) {
        
    }
    
    private function processPythonResource($node) {
        
    }
    
    /**
     * We are going to hold off on this (for now)
     * 
     * @param object $node
     */
    private function processResource($node) {
        if (isset($node['type'])) {
            switch (strtolower($node['type'])) {
                case 'js'   :
                    $this->processJSResource($node);
                    break;
                case 'py'   :
                    $this->processPythonResource($node);
                    //Really? Are we really going to go there?
                    break;
                default     :
                    break;
            }
        } else {
            //throw exception that no 'type' has been found for the resource
        }
    }
    
    /**
     * Punches out the code for handling in-line PHP
     * 
     * @param object $node
     */
    private function processPhp($node=false) {
        print ($this->tabs()."?><?php\n");
        if ($code = (isset($node['namespace']) && isset($node['resource'])) ?  \Module::resource('php',$node['namespace'],$node['resource'],[],true) : (isset($node[0]) ? $node[0] : '')) {
            foreach (explode("\n",$code) as $line) {
                print($this->tabs().$line."\n");
            }
        }
        print ($this->tabs()."?><?php\n");
    }
    
    /**
     * Punches out the code that signals to abort processing...
     *
     * @param object $node
     */
    private function processAbort($node) {
        $val = $node['value'] ?? 'TRUE';
        print($this->tabs().'$abort = '.$val.';'."\n");
        print($this->tabs().'break;'."\n");
    }

    /**
     * From the XML, log either a super global, value from a method, or something else
     * 
     * @param object $node
     */
    private function processLog($node) {
        $source = '';
        $target = 'general';
        if (isset($node['output'])) {
            $target = $node['output'];
        }
        //now we try to figure out the "source" of the logged data
        if (isset($node['source'])) {
            $source = '$_'.strtoupper($node['source']);
            if (isset($node['var'])) {
                $source .= "['".$node['var']."']";
            }        
        } else {
            if (isset($node['id'])) {
                $source .= '$'.$node['id'];
                if (isset($node['method'])) {
                    $source .= '->'.$node['method'].'()';
                }
            }
            if (isset($node['model']) || (isset($node['assign']))) {
                $source .= ($node['model'] ?? $node['assign']);
            }
        }
        if ($source && $target) {
            print($this->tabs().'\Log::'.$target.'('.$source.");\n");
        }
    }
    
    /**
     * Punch out the assignment option code
     * 
     * @param object $node
     */
    private function processAssign($node) {
        if (isset($node['value'])) {
            print($this->tabs().'$'.$node['var'].' = $models["'.$node['var'].'"] = "'.$node['value'].'";'."\n");
        } else {
            if (isset($node['id']) && isset($node['method'])) {
                print($this->tabs().'$'.$node['var'].' = $models["'.$node['var'].'"] = $'.$node['id'].'->'.$node['method'].'();'."\n");
            } else {
                throw new \Exceptions\ControllerParmeterException("Assign parameter is missing an ID to map to.  Add an ID attribute to the element",20);
                print("\nInvalid Assign attribute, add an ID to complete it.  Assign works with elements tagged with an ID\n\n");                
            }
        }
    }

    private function processFile($node) {
        
    }
    private function processIncrement($node) {
        
    }
    private function processDecrement($node) {
        
    }
    private function processExpression($node) {
        
    }
    
    /**
     * Since PHP establishes a lock on a session file, only one process at a time can write to it.  If there are multiple AJAXS requests hitting the server, they will
     * end up blocking one another.  If your action or component doesn't need to write to the session, it is a good idea to release, or "unblock" the session
     * by setting 'blocking="off"' on your element
     *
     * @param string $statement
     */
    private function blockingStatement($flag=true) {
        if ($flag) {
            print($this->tabs()."Environment::block();\n");
        } else {
            print($this->tabs()."Environment::unblock();\n");
        }
    }

    /**
     * If the <action /> statement has an 'audit=""' attribute, we will add a step to record this action 
     * 
     * @param string $audit
     */
    private function handleAudit($audit=false) {
        $track = ['TRUE'=>true,'YES'=>true,'Y'=>true,'ON'=>true];               //will do an audit if any of these values are present
        if ($audit) {
            if (isset($track[strtoupper($audit)])) {
                print($this->tabs().'$skip = ["humble_framework_method"=>true,"humble_framework_namespace"=>true,"humble_framework_controller"=>true];'."\n");
                print($this->tabs().'$audit = \Humble::entity("humble/audit/log");'."\n");
                print($this->tabs().'$audit->setNamespace(\Humble::_namespace());'."\n");
                print($this->tabs().'$audit->setController(\Humble::_controller());'."\n");
                print($this->tabs().'$audit->setAction(\Humble::_action());'."\n");
                print($this->tabs().'$audit->setId(\Environment::whoAmI())'.";\n");
                print($this->tabs().'$audit->setIdentity(\Environment::whoAmIReally())'.";\n");
                print($this->tabs().'$audit->setTimestamp(date("Y-m-d H:i:s"))'.";\n");
                print($this->tabs().'foreach ($_REQUEST as $var => $val) {'."\n");
                print($this->tabs(1).'if (!isset($skip[$var])) {'."\n");
                print($this->tabs(1).'$method = "set".underscoreToCamelCase($var,true)'.";\n");
                print($this->tabs().'$audit->$method($val);'."\n");
                print($this->tabs(-1)."}\n");
                print($this->tabs(-1)."}\n");
                print($this->tabs().'$audit->save();'."\n");
            }
        }
    }
    
    /**
     * For each XML DOM node encountered, routes to the proper handler
     *
     * @param array $node
     */
    private function processNode($tag,$node) {
        switch (strtolower($tag)) {
            case    "parameter"     :   $this->processParameter($node);
                                        break;
            case    "model"         :   $this->processModel($node);
                                        break;
            case    "collection"    :
            case    "mongo"         :   $this->processMongo($node);
                                        break;
            case    "entity"        :   $this->processEntity($node);
                                        break;
            case    "resource"      :   $this->processResource($node);
                                        break;
            case    "broker"        :   $this->processBroker($node);
                                        break;
            case    "file"          :   $this->processFile($node);
                                        break;
            case    "output"        :   $this->processOutput($node);
                                        break;
            case    "helper"        :   $this->processHelper($node);
                                        break;
            case    "view"          :   $this->processView($node);
                                        break;
            case    "views"         :   $this->processViews($node);
                                        break;
            case    "chain"         :   $this->processChain($node);
                                        break;
            case    "redirect"      :   $this->processRedirect($node);
                                        break;
            case    "action"        :   $this->processChainedAction($node);
                                        break;
            case    "switch"        :   $this->processSwitch($node);
                                        break;
            case    "if"            :   $this->processIf($node);
                                        break;
            case    "exception"     :   $this->processException($node);
                                        break;
            case    "abort"         :   $this->processAbort($node);
                                        break;
            case    "log"           :   $this->processLog($node);
                                        break;
            case    "assign"        :   $this->processAssign($node);
                                        break;
            case    "inc"           :
            case    "increment"     :   $this->processIncrement($node);
                                        break;
            case    "dec"           :
            case    "decrement"     :   $this->processDecrement($node);
                                        break;
            case    "math"          :   $this->processExpression($node);
                                        break;                                    
            case    "header"        :   $this->processHeader($node);
                                        break;
            case    "cache"         :   $this->processCache($node);
                                        break;
            case    "flag"          :   $this->processFlag($node);
                                        break;                                    
            case    "project"       :   $this->processProject($node);
                                        break;
            case    "app"           :
            case    "application"   :   $this->processApplication($node);
                                        break;
            case    "env"           :
            case    "environment"   :   $this->processEnvironment($node);
                                        break;
            case    "access"        :   $this->processAccessControl($node);
                                        break;
            case    "php"           :   $this->processPhp($node);
                                        break;
            default                 :   break;

        }
    }

    /**
     * If CSRF (Cross Site Request Forgery) protection is set, then we will be looking for the 3 required values necessary to effect this, otherwiese we dont do anything
     * 
     * @param string $parameters
     */
    private function processCSRFProtection($parameters=false) {
        $opts = [];
        foreach (explode(',',$parameters) as $token) {
            $parts = explode("=",$token);
            $opts[$parts[0]] = $parts[1];
        }
        
        if (($token = isset($opts['csrf_token']) ? $opts['csrf_token'] : false) && ($var = isset($opts['csrf_session_variable']) ? $opts['csrf_session_variable'] : false) && ($tab_id = isset($opts['csrf_tab_id']) ? $opts['csrf_tab_id'] : false)) {
            print($this->tabs().'if (!isset($_SESSION["'.$var.'"][$_REQUEST["'.$tab_id.'"]]) || ($_SESSION["'.$var.'"][$_REQUEST["'.$tab_id.'"]] !== $_REQUEST["'.$token.'"])) {'."\n");
            print($this->tabs(1)."\HumbleException::standard(new Exception('Bad Request, Possible Security Issue',16),'Form Failure','csrf');\n");
            print($this->tabs().'header("HTTP/1.1 400 Bad Request");'."\n");
	    print($this->tabs()."die();\n");            
            print($this->tabs(-1)."}\n");
        } else {
            die('You had a csrf parsing problem on '.$parameters."\n");
        }
    }
    
    /**
     * Punches out the code that limits execution to a set number of threads, stored in the cache
     * 
     * @param string $options
     * @return bool
     */
    private function manageThrottle($options=false) {
        $throttle = false;
        if (\Environment::cachingEnabled()) {                                   //might need to add this to the punched out code as well
            $opts = explode('=',$options);
            print($this->tabs().'$tCtr = 0; $execution = false; $throttle='.$opts[1].";\n");
            switch ($opts[0]) {
                case 'uid'          :
                case 'userid'       :
                case 'user_id'      :
                    //now punch the cache management code based on uid
                    $throttle = true;
                    print($this->tabs().'while ($tCtr++ < 10 && !$execution) {'."\n");
                    print($this->tabs(1).'$obs = (int)Humble::cache("throttle-uid-".$uid);'."\n");
                    print($this->tabs().'if ($obs >= $throttle) {'."\n");
                    print($this->tabs(1)."usleep(333);\n");
                    print($this->tabs().'$obs = (int)Humble::cache("throttle-uid-".$uid);'."\n");
                    print($this->tabs(-1)."} else {\n");
                    print($this->tabs(1).'$execution = true;'."\n");
                    print($this->tabs(-1)."}\n");
                    print($this->tabs(-1)."}\n");
                    print($this->tabs().'Humble::cache("throttle-uid-".$uid,$obs+1);'."\n");                    
                    break;
                case 'ip'           :
                case 'ipaddress'    :
                case 'ip_address'   :
                    $throttle = true;
                    print($this->tabs().'while ($tCtr++ < 10 && !$execution) {'."\n");
                    print($this->tabs(1).'$obs = (int)Humble::cache("throttle-ip-".$ip_address);'."\n");
                    print($this->tabs().'if ($obs >= $throttle) {'."\n");
                    print($this->tabs(1)."usleep(333);\n");
                    print($this->tabs().'$obs = (int)Humble::cache("throttle-ip-".$ip_address);'."\n");
                    print($this->tabs(-1)."} else {\n");
                    print($this->tabs(1).'$execution = true;'."\n");
                    print($this->tabs(-1)."}\n");
                    print($this->tabs(-1)."}\n");
                    print($this->tabs().'Humble::cache("throttle-ip-".$ip_address,$obs+1);'."\n");                    
                    break;
                default :
                    print($this->tabs().'//NO VALID THROTTLE OPTION WAS FOUND OR ABLE TO BE HANDLED'."\n");
                    break;
            }
        }
        return $throttle;
    }

    /**
     * Punches out the cleanup throttling code... reducing the number of active thread count in cache by 1
     * 
     * @param string $options
     * @return $this
     */
    private function cleanupThrottle($options=false) {
        if (\Environment::cachingEnabled()) {                                   //might need to add this to the punched out code as well
            $opts = explode('=',$options);
            switch ($opts[0]) {
                case 'uid'          :
                case 'userid'       :
                case 'user_id'      :
                    //now punch the cache management code based on uid
                    print($this->tabs().'$obs = (int)Humble::cache("throttle-uid-".$uid);'."\n");
                    print($this->tabs().'if ($obs > 0) {'."\n");
                    print($this->tabs(1).'Humble::cache("throttle-uid-".$uid,--$obs);'."\n");
                    print($this->tabs(-1)."}\n");
                    break;
                case 'ip'           :
                case 'ipaddress'    :
                case 'ip_address'   :
                    $throttle = true;
                    //now punch the cache management code based on uid
                    print($this->tabs().'$obs = (int)Humble::cache("throttle-ip-".$ip_address);'."\n");
                    print($this->tabs().'if ($obs > 0) {'."\n");
                    print($this->tabs(1).'Humble::cache("throttle-ip-".$ip_address,--$obs);'."\n");
                    print($this->tabs(-1)."}\n");
                    break;
                default :
                    print($this->tabs().'//NO VALID THROTTLE OPTION WAS FOUND OR ABLE TO BE HANDLED'."\n");
                    break;
            }
        }
        return $this;
    }
    
    /**
     * Handles detecting idempotent value and returns previous result if this is a duplicate
     * 
     * @param string $key
     */
    private function processInitialIdempotent($key=false) {
        if ($key) {
            print($this->tabs().'$idem_value = "";'."\n");     
            print($this->tabs().'if (!isset($_REQUEST["'.$key.'"])) {'."\n");
            print($this->tabs(1)."throw new \Exceptions\IdempotentException('Idempotent variable <i style=\'color: red\'>".$key."</i> is missing',16);\n");
            print($this->tabs()."die();\n");
            print($this->tabs(-1)."}\n");
            print($this->tabs().'if ($idempotent = (isset($_REQUEST[\''.$key.'\']) && $_REQUEST[\''.$key.'\'])) {'."\n");
            print($this->tabs(1).'$idem_value = $_REQUEST["'.$key.'"];'."\n");
            print($this->tabs().'$result = Humble::cache("idempotent-'.$key.'-".$idem_value);'."\n");
            print($this->tabs().'if ($result) {'."\n");
            print($this->tabs(1).'print((is_array($result) ? json_encode($result) : $result));'."\n");
            print($this->tabs().'\Log::warning("Idemptotent issue encountered, key=[\''.$key.'\']");'."\n");
            print($this->tabs().'die(); //?'."\n");
            print($this->tabs(-1).'} else {'."\n");
            print($this->tabs(1).'Humble::cache("idempotent-'.$key.'-".$idem_value,"In Progress",300);'."\n");
            print($this->tabs().'ob_start();'."\n");
            print($this->tabs(-1).'}'."\n");
            print($this->tabs(-1).'}'."\n");
        }
        return $this;
    }
    
    /**
     * if an Idempotent is active, handles capturing the result so we can return it later without duplicate processing
     * 
     * @param string $key
     */
    private function processFinalizedIdempotent($key=false) {
        if ($key) {
            print($this->tabs().'if ($idempotent) {'."\n");
            print($this->tabs(1).'if ($result = ("'.$this->response().'" ? Humble::response() : ob_get_flush())) {'."\n");
            print($this->tabs(1).'\Humble::cache("idempotent-'.$key.'-".$idem_value,$result,300);'."\n");
            print($this->tabs(-1).'}'."\n");
            print($this->tabs(-1).'}'."\n");
        }
        return $this;
    }
    
    /**
     * IF the 'event' flag was set on the action, then create a new trigger event and pass in all of the data this action received
     * 
     * @param array $action
     */    
    private function processActionEvent($action=false) {
        if ($action && isset($action['event'])) {
            //first we register the event
            //then we trigger it
            $e = \Humble::entity('paradigm/events');
            if ($this->_namespace()) {
                $e->setNamespace($this->_namespace());
            }
            $e->setEvent($action['event'])->setEventTypeId(HUMBLE_ACTION_EVENT)->setComment(isset($action['comment']) ? $action['comment'] : '')->save();
            $id      = $this->helper->_uniqueId();
            print($this->tabs().'$TRIGGER_'.$id.' = \Event::getTrigger();'."\n");
            if (isset($action['passalong'])) {
                $fields = explode(",",$action['passalong']);
                foreach ($fields as $field) {
                    $field_opts = [];
                    $value      = $field;
                    if (strpos($field,':')) {
                        $field_opts = explode(':',$field);
                        $value = $field = $field_opts[0];
                        for ($i=1; $i<count($field_opts); $i++) {
                            $o = explode('=',$field_opts[$i]);
                            if (strtolower($o[0])==='value') {
                                $value = (isset($o[1])) ? $o[1] : $field;
                            }
                        }
                    }
                    print($this->tabs().'if (isset($_REQUEST["'.$field.'"])) {'."\n");
                    print($this->tabs(1).'$TRIGGER_'.$id.'->_arguments("'.$value.'",$_REQUEST["'.$field.'"]);'."\n");
                    print($this->tabs(-1).'}'."\n");
                }
            }
            foreach ($this->arguments as $source => $arguments) {
                if (($source !== '$models') && ($source !== "CLASS")) {
                    foreach ($arguments as $field => $arg) {
                        print($this->tabs().'if (isset('.$source.'["'.$field.'"])) {'."\n");
                        print($this->tabs(1).'$TRIGGER_'.$id.'->_arguments("'.$arg.'",'.$source.'["'.$field.'"]);'."\n");
                        print($this->tabs(-1).'}'."\n");
                    }
                }
            }
            $line = '$TRIGGER_'.$id.'->emit("'.$action['event'].'")';
            print($this->tabs().($this->response() ? 'Humble::response('.$line.')' : $line).";\n"); 
        }
    }
    private function processActionNode($tag2,$action,$init) {
        $throttle = false; 
        $idempotent = isset($action['idempotent']) ? $action['idempotent'] : false;
        if (isset($action['response'])) {
            $this->response($this->trueish($action['response']));
        }
        if (isset($action['blocking'])) {
            $this->blocking($this->trueish($action['blocking']));
        }
        if (strtolower($tag2) === 'default') {
            return $action;
        }
        if ($tag2==='defaultAction') {
            print($this->tabs().'default :'."\n");            
        } else {
            print($this->tabs(1).'case "'.$action['name'].'":'."\n");
        }
        $this->tabs(1);
        if (isset($action['throttle'])) {
            $throttle = $this->manageThrottle($action['throttle']);
        }        
        if (isset($action['CSRF_PROTECTION'])) {
            $this->processCSRFProtection((string)$action['CSRF_PROTECTION']);
        }
        $this->resetParameters();
        if (isset($attr['authorize'])) {
            // Authorize will identify a model that must return 'true' to allow this action to execute, otherwise will get a JSON based exception (or not)
            // If the attribute 'method' isn't specified, the default method will be 'authorize()'
            // Primarily for when building REST APIs
        }
        $this->processInitialIdempotent($idempotent);
        if (isset($action['map'])) {
            $map = explode('/',$action['map']);
            foreach ($map as $idx => $varname) {
                if ($varname) {
                    print($this->tabs().'if (!isset($_REQUEST["'.$varname.'"])) { $_REQUEST["'.$varname.'"] = $mappings['.$idx.']; }'."\n");
                }
            }
        }                  
        $this->actionId = $this->helper->_uniqueId();
        if (isset($action['request']) && (strtoupper($action['request']) == 'JSON')) {
            $this->handleJSONRequest($action);
        }
        if (!$this->blocking()) {
            $this->blockingStatement($this->blocking());
        }                
        print($this->tabs().'$P_'.$this->actionId.' = [];'."\n");
        if (isset($action['output'])) {
            switch (strtolower($action['output'])) {
                case 'html'     :   print($this->tabs()."header('content-type: text/html');\n");
                                    break;
                case 'csv'      :   print($this->tabs()."header('content-type: text/csv');\n");
                                    break;
                case 'xml'      :   print($this->tabs()."header('content-type: text/xml');\n");
                                    print($this->tabs()."\Environment::application('exceptions',false,'XML');\n");                    
                                    break;
                case 'json'     :   print($this->tabs()."header('content-type: application/json');\n");
                                    print($this->tabs()."\Environment::application('exceptions',false,'JSON');\n");
                                    break;
                case 'javascript':
                case 'js'       :   print($this->tabs()."header('content-type: application/javascript');\n");
                                    break;
                case 'pdf'       :  print($this->tabs()."header('content-type: application/pdf');\n");
                                    break;
                case 'yaml'     :   print($this->tabs()."header('content-type: text/yaml');\n");
                                    break;
                case 'text'     :   print($this->tabs()."header('content-type: text/plain');\n");
                                    break;                                        
                default         :   print($this->tabs()."header('content-type: application/octet-stream');\n");
                                    break;
            }
        }
        if (isset($action['disposition']) || isset($action['filename'])) {
            $filename    = isset($action['filename']) ? '; filename="'.$action['filename'].'"' : "";
            $disposition = isset($action['disposition']) ? $action['disposition'] : 'attachment'; 
            print($this->tabs()."header('Content-Disposition: ".$disposition.$filename."');\n");
        }                
        //Handles if we are receiving raw json data...
        if (isset($action['input'])) {
            switch (strtolower($action['input'])) {
                case "json" :
                    print($this->tabs().'$_JSON = json_decode((string)file_get_contents("php://input"),true);'."\n");
                    break;
                case "xml"  : 
                    //@TODO: do something here?
                    break;
            }
        }
        //Handles options for the variables you want to "pass-along" to the view
        if (isset($action['passalong'])) {
            if ((string)$action['passalong'] === '*') {
                print($this->tabs().'foreach ($_REQUEST as $var => $val) {'."\n");
                print($this->tabs(1).'$models[$var] = $val;'."\n");
                print($this->tabs(-1)."}\n");
            } else {
                $fields = explode(",",$action['passalong']);

                foreach ($fields as $field) {
                    $format = ''; $required = false; $default = ''; $value = $field; //Remember, "value" is the name of the field in the initial request object
                    if (strpos($field,':')!==false) {
                        $f      = explode(':',$field);
                        $field  = $f[0]; 
                        $value  = $f[0];
                        $ll     = count($f);
                        for ($ii=1; $ii < $ll; $ii++) {
                            $param  = $f[$ii];
                            $optval = true;
                            if (strpos($param,'=')) {
                                $opt    = explode('=',$param);
                                $param  = $opt[0];
                                $optval = $opt[1];
                            }
                            switch (strtolower($param)) {
                                case "format"   :
                                    $format = $optval;
                                    break;
                                case "value"    :
                                    $value = $optval;
                                    break;
                                case "default" :
                                    $default = $optval;
                                    break;
                                case "required" :
                                    $required = $optval;
                                    break;
                                default         : break;
                            }
                        }
                    }
                    if ($default) {
                        if ($default = $this->processDefault($default,$format)) {
                            print($this->tabs().'$_REQUEST["'.$field.'"] = $_REQUEST["'.$field.'"] ?? '.$default.";\n");
                        }
                    }                
                    if ($required) {
                        $this->processRequired($required,'$_REQUEST',$field);
                    }
                    if ($format) {
                        $this->processFormat(strtolower($format),'$_REQUEST',$field,$required,$default);                            
                    }

                    print($this->tabs().'$models[\''.$value.'\'] = isset($_REQUEST[\''.$field.'\']) ? $_REQUEST[\''.$field.'\'] : '.($default ? $default : 'null').';'."\n");
                }
            }
        }
        if (isset($action['audit'])) {
            $this->handleAudit($action['audit']);
        }                
        if (isset($action['required'])) {
            $fields = explode(",",$action['required']);                 //I forgot I put this in there... must have been drinking and coding...
            foreach ($fields as $field) {
                print($this->tabs().'if (!isset($_REQUEST["'.$field.'"])) { throw new \Exceptions\ValidationRequiredException("A value has not been set for the variable <i style=\'color: red\'>'.$field.'</i>",12); }'."\n");
            }
        }
        foreach ($action as $tag => $node) {
            $this->processNode($tag,$node);
        }
        /**
         * IF A class was specified on the action, instantiate the class, and call the "execute" method after passing in all the models
         * 
         * This is a rarely used feature which is still hanging around from when this framework was just trying to be a PHP version of Struts II
         */
        if (isset($action['class']) && isset($action['namespace'])) {
            $class  = $action['class'];
            $ns     = $action['namespace'];
            $id     = (isset($action['id'])) ? $action['id'] : $this->helper->_uniqueId();
            print($this->tabs().'$v_'.$id." = \Humble::model('".$ns."/".$class."');\n");
            //might need to add the action model to the list of models for the view... what are the pros and cons?  DEBATE!
            print($this->tabs().'foreach ($models as $mdl => $val) {'."\n");
            $this->tabs(1);
            print($this->tabs().'$mthd = "set".underscoreToCamelCase($mdl,true);'."\n");
            print($this->tabs().'$v_'.$id.'->$mthd($val);'."\n");
            $this->tabs(-1);
            print($this->tabs()."}\n");
            print($this->tabs().'$v_'.$id.'->execute();'."\n");         //maybe allow them to pass in the name of the method?  Could be dangerous...
        }
        $this->processActionEvent($action);
        $this->processFinalizedIdempotent($idempotent);
        //-----------------------------------------------------------------------
        if ($throttle) {
            $this->cleanupThrottle($action['throttle']);
        }
        print($this->tabs(-1)."break;\n");
        $this->tabs(-1);
        $this->blocking($init['blocking']);                             //Set blocking and response back to global value if it was overriden at the action level
        $this->response($init['response']);
        return false;
    }
    /**
     * This controls the translation of the controller XML into PHP
     * 
     * @param string $xml
     */
    private function generateController($xml)    {
        $this->controller = $xml['name'];
        $attrs            = $xml->attributes();
        $info             = \Humble::module($this->namespace);
        $templater        = (isset($attrs['use']) ? $attrs['use'] : $info['templater']);
        $this->verifyIncludesExist($templater);
        print($this->includes['banner']);
        print("<?php\n");
        print($this->tabs().'$templater  =  '."'".$templater."';"."\n");
        print($this->tabs().'$controller =  '."'".$this->controller."';"."\n");
        print("?>\n");
        print($this->includes['common_header']);
        print($this->includes['templater_header']);
        $controller       = $xml[0];
        $defaultAction    = false;
        foreach ($controller as $tag3 => $actions) {
            print("<?php\n");
            print($this->tabs().'function processMethod($method) {'."\n");
            print($this->tabs(1).'global $models;'."\n");
            print($this->tabs().'global $mappings;'."\n");
            print($this->tabs().'global $view;'."\n");
            print($this->tabs().'global $views;'."\n");
            print($this->tabs().'global $chainActions;'."\n");
            print($this->tabs().'global $chainControllers;'."\n");
            print($this->tabs().'global $abort;'."\n");
            print($this->tabs().'global $uid;'."\n");
            print($this->tabs().'global $ip_address;'."\n");
            print($this->tabs().'global $idempotent;'."\n");
            print($this->tabs()."ob_start();\n");
            print($this->tabs().'switch ($method) {'."\n");
            $attr = $actions->attributes();
            if (isset($attr['blocking'])) {
                $this->blocking($this->trueish($attr['blocking']));
            }            
            if (isset($attr['response'])) {
                $this->response($this->trueish($attr['response']));
            }            
            $init = [
                'blocking' => $this->blocking(),
                'response' => $this->response()
            ];

            foreach ($actions as $tag2 => $action ) {
                $defaultAction = $this->processActionNode($tag2,$action,$init);
            }
            if ($defaultAction !== false) {
                //handle default action here
                $this->processActionNode('defaultAction',$defaultAction,$init);                
            } else {
                print($this->tabs()."default :\n");
                print($this->tabs(1)."\HumbleException::standard(new Exception('Can Not Route Request, Undefined Action',12),'Request Error','routing');\n");
                print($this->tabs().'if (substr(php_sapi_name(), 0, 3) == "cgi") {'."\n");
                print($this->tabs(1).'header("Status: 400 Bad Request");'."\n");
                print($this->tabs(-1)."} else {\n");
                print($this->tabs(1).'header("HTTP/1.1 400 Bad Request");'."\n");
                print($this->tabs(-1)."}\n");
                print($this->tabs()."die();\n");
                print($this->tabs(-1).'break; '."\n");
            }
            print($this->tabs(-1)."}\n");
            print($this->tabs().'$output = ob_get_clean();'."\n");
            print($this->tabs().'if ($output) {' ."\n");
            print($this->tabs(1).'\Log::console($output);' ."\n");
            print($this->tabs(-1).'}' ."\n");
            
            print($this->tabs(-1)."}\n".'processMethod($method);'."\n?>\n");
            print($this->includes['common_body']);
            print($this->includes['templater_footer']);
            print($this->includes['common_footer']);
        }
    }

    /**
     * Does not use Unity because when doing initial install/compile, Unity isn't available
     * 
     * @param type $identifier
     * @param type $stamp
     */
    private function stampIt($identifier,$stamp)   {
        $module = explode('/',$identifier);
        $query = <<<SQL
            insert into humble_controllers
                (namespace,controller,compiled)
            values
                ('{$module[0]}','{$module[1]}','{$stamp}')
              on duplicate key
                update compiled = '{$stamp}'
SQL;
       $this->_db->query($query);
    }
    
    /**
     * Does a check to make sure the controller syntax is valid
     * 
     * @param type $identifier
     * @throws \Exceptions\InvalidControllerSyntaxException
     */
    public function syntaxCheck($identifier=false) {
        $parts    = explode('/',$identifier);
        $location = str_replace(["\r","\n","\m"],['','',''],((strncasecmp(PHP_OS, 'WIN', 3) === 0)) ? `where php.exe` : `which php`);
        $cmd      = $location.' CLI.php --sc namespace='.$parts[0].' controller='.$parts[1];
        exec($cmd,$output,$rc);
        if (count($output)) {
            $message = implode("\n",$output);
            throw new \Exceptions\InvalidControllerSyntaxException($message,12);
            die();
        }
        return true;
    }
    
    /**
     * It compiles... name says it all
     * 
     * @param string $identifier
     * @param type $force
     * @throws \Exceptions\MalformedXMLException
     * @throws \Exceptions\MissingControllerXMLException
     */
    public function compile($identifier=false,$force=true)    {
        if ($identifier===false) {
            $source          = $this->getFile();
            $controller      = explode("/",$source);
            $controller      = $controller[count($controller)-1];
            $this->component = $controller     = substr($controller,0,strpos($controller,'.xml'));
        } else {
            $data            = explode('/',$identifier);
            $this->namespace = $namespace      = $data[0];
            $this->component = $controller     = $data[1];
            $source          = $this->getSource();
            if (!$source) {
                $mod    = \Humble::module($namespace);
                $source = 'Code/'.$mod['package'].'/'.str_replace(['_'],['/'],$mod['controllers']);
            }
            $source          = $source.'/'.$controller.'.xml';
        }
        $mod    = \Humble::module($namespace);
        if (!$this->getDestination()) {
            $this->setDestination($mod['package'].'/'.str_replace(['_'],['/'],$mod['controller_cache']));
        }
        if (file_exists($source)) {
            $this->xml = file_get_contents($source);
            if ($this->isValidXML($this->xml)) {
                ob_start();
                $this->generateController(new \SimpleXMLElement($this->xml));
                $result = ob_get_clean();
                if (!is_dir($this->getDestination())) {
                    @mkdir($this->getDestination());
                }
                $output = $this->getDestination().'/'.$controller.'Controller.php';
                if (!file_put_contents($output,$result)) {
                    print("Wasn't able to write out compiled controller to $output \n");
                }
                if (!$identifier) {
                    $identifier = $mod['namespace'].'/'.$controller;
                }
                $this->stampIt($identifier,$compiled = date("Y-m-d, H:i:s", filemtime($source)));
                \Humble::cache('controller-'.$identifier,['compiled' => $compiled]);
            } else {
                $message='';
                foreach ($this->errors as $idx => $error) {
                    $message .= 'LINE: '.$error->line.', COL: '.$error->column.' - '.$error->message."\<br />";
                }
                throw new \Exceptions\MalformedXMLException("The Controller XML [".$source."] is malformed.<ul>".$message.'</ul>',20);
                print("\nThe XML is not valid or malformed [".$source."]\n\n");
            }
        } else {
            throw new \Exceptions\MissingControllerXMLException("The Controller XML [".$source."] was not found.",20);
            print("Could not find source file: ".$source);
        }
        return true;
    } 

    /**
     *
     *
     * @param type $file
     */
    public function compileFile($file=false) {
       if ($file) {
           $parts       = explode('/',$file);
           $module      = \Humble::entity('humble/modules')->setModule($parts[2])->load(true);
           $controller  = explode('.',$parts[count($parts)-1]);
           print("\n".'Compiling controller '.$file."\n\n");
           $this->compile($module['namespace'].'/'.$controller[0]);
       }
       return $this;
    }

    /**
     * Accessors and Mutators
     * 
     */
    public function getXML()  {
        return $this->xml;
    }
    public function setNamespace($arg)   {   $this->namespace         = $arg;             }
    public function setComponent($arg)   {   $this->component         = $arg;             }
    public function setSource($arg)      {   $this->source            = 'Code/'.$arg;     }
    public function getSource()          {   return $this->source;                        }
    public function getDestination()     {   return $this->destination;                   }
    public function setDestination($arg) {   $this->destination       = 'Code/'.$arg;     }
}
