<?php
namespace Code\Framework\Humble\Models;

/**
 * Any ORM Engine (MySQL, Postgres, etc) must implement these methods
 */
interface ORMEngine {
    public function connect();                                                  //DB connect logic relative to platform
    public function entities();                                                 //List of entities relative to platform
    public function listEntities();                                             //normalized list of entities regardless of platform
    public function query($query);                                              //Performs a query
    public function buildWhereClause($useKeys);                                 //Constructs a "where" clause while respecting platform differences
    public function calculateStats($noLimitQuery,&$results);
    public function buildOrderByClause();
    public function addLimit($page);
    public function clone($newTable);
    public function close();
}

/**
 *
 * DB Engine Parent
 *
 * Parent class for all supported DB engines
 *
 * PHP version 7.0+
 *
 * @category   Logical Model
 * @package    Core
 * @author     Rick Myers <rick@humbleprogramming.com>
 */
class ORM
{

    protected $_unity       = null;
    protected $shortList    = [ 'Humble',
                                'Code\Framework\Humble\Helpers\Installer',
                                'Code\Framework\Humble\Helpers\Updater',
                                'Code\Framework\Humble\Helpers\Compiler'
                              ]; //These classes are allowed to specifically request a connection to the DB
    
    /**
     * Constructor
     */
    public function __construct() {
        //nop
    }
    
    /**
     * This is a link back to the Unity object for daisy chaining methods
     * 
     * @param object $caller
     */
    public function unity($unity=false) {
        if ($unity === false) {
            if (!$this->_unity) {
                //This is a bit of a hack... a few helper tools need direct access to the DB, this gets them that without actually being an entity
                $this->_unity = new class('\\Humble\\Helper') extends \Code\Framework\Humble\Entities\Unity {
                    private $anon_class = null;
                    public function __construct($a) {
                        parent::__construct();
                        $this->anon_class = $a;
                    }
                    public function className() {  return $this->anon_class; }
                };
            }
            return $this->_unity;
        }
        $this->_unity = $unity;
        return $this;
    }
    
    /**
     * Converts the underscore used in variable names to camel case
     * 
     * @param type $string
     * @param type $first_char_caps
     * @return type
     */
    protected function underscoreToCamelCase($string, $first_char_caps=false) {
        return preg_replace_callback('/_([a-z])/', function ($c) { return strtoupper($c[1]); }, (($first_char_caps === true) ? ucfirst($string) : $string));
    }    
 
    /**
     *
     * @param type $rs
     * @return type
     */
    protected function translateResultSet($rs=null)	{
	$n_rs = [];
	if (($rs) && $rs->num_rows > 0) {
            while ($row = $rs->fetch_assoc()) {
                $n_rs[] = $row;
            }
        }
	return $n_rs;
    }

}