<?php
namespace Code\Framework\Humble\includes;
/**
    ______                                             __  
   / ____/________ _____ ___  ___ _      ______  _____/ /__
  / /_  / ___/ __ `/ __ `__ \/ _ \ | /| / / __ \/ ___/ //_/
 / __/ / /  / /_/ / / / / / /  __/ |/ |/ / /_/ / /  / ,<   
/_/   /_/___\__,_/_/ /_/_/_/\___/|__/|__/\____/_/  /_/|_|  
        /  _/___  _____/ /_____ _/ / /__  _____            
        / // __ \/ ___/ __/ __ `/ / / _ \/ ___/            
      _/ // / / (__  ) /_/ /_/ / / /  __/ /                
     /___/_/ /_/____/\__/\__,_/_/_/\___/_/                 
                                                           
        Not always this way... but still
 */
class Installer {
    
    private array  $vars         = [];
    private array  $report       = [];
    private        $updater      = null;
    private        $installer    = null;
    private array  $modules      = [];
    private float  $percent      = 0.0;
    private int    $ctr          = 0;
    private        $admin_id     = 0;
    private        $user_id      = 0;
    private string $exit = <<<HTML
     ?>
            <script>
              window.location.href = '/index.html?message=Installation complete, please log in
            </script>
     <?php
HTML;
    
    /**
     * Let's just save off the project
     */
    public function __construct($project) {
        print('<pre>');
        $this->vars['project'] = $project;
    }

    /**
     * Steps to perform the install
     * 
     * @return array
     */
    public function steps() : array {
        return [
            [
                'method'        => 'prep',
                'step'          => 'Initialization',
                'description'   => 'Installation Preparation',
                'error'         => 'Error writing to Settings file'
            ],
            [
                'method'        => 'init',
                'step'          => 'Initialization',
                'description'   => 'Object Instantiation',
                'error'         => 'Error while trying to create installation objects'
            ],
            [
                'method'        => 'registerApplication',
                'step'          => 'Registration',
                'description'   => 'Register Installation',
                'error'         => 'Error while trying to register application'
            ],
            [
                'method'        => 'install',
                'step'          => 'Installation',
                'description'   => 'Framework Module Install',
                'error'         => 'Error while installing a core module'
            ],
            [
                'method'        => 'create',
                'step'          => 'Module Creation',
                'description'   => 'Application Module Create',
                'error'         => 'Error while creating application main module'
            ],
            [
                'method'        => 'update',
                'step'          => 'Installation',
                'description'   => 'Framework Module Update',
                'error'         => 'Error while updating a core module'
            ],
            [
                'method'        => 'redisUpdate',
                'step'          => 'Tailoring',
                'description'   => 'Update if REDIS selected',
                'error'         => 'Error while updating files for REDIS support'
            ],
            [
                'method'        => 'tailor',
                'step'          => 'Tailoring',
                'description'   => 'Customizing Application',
                'error'         => 'Error while customizing application'
            ],
            [
                'method'        => 'createRolesAndRelationships',
                'step'          => 'Users',
                'description'   => 'Roles and Relationships',
                'error'         => 'Error while creating roles and relationships'
            ],            
            [
                'method'        => 'registerUser',
                'step'          => 'Users',
                'description'   => 'Register Initial User',
                'error'         => 'Error while registering first user'
            ],            
            [
                'method'        => 'registerAdministrator',
                'step'          => 'Users',
                'description'   => 'Register Administrator',
                'error'         => 'Error while registering application administrator'
            ],
            [
                'method'        => 'adminApp',
                'step'          => 'Creation',
                'description'   => 'Create Admin App',
                'error'         => 'Error while creating administration app'
            ],
            [
                'method'        => 'finish',
                'step'          => 'Finalizing',
                'description'   => 'Finish Installation',
                'error'         => 'Error while finishing the installation'
            ]            
        ];
    }
    
    /**
     * Updates the status file containing installation progress
     * 
     * @param type $stage
     * @param type $step
     * @param type $percent
     * @param type $log
     * @return bool
     */
    public function postUpdate($stage='Preparing',$step='Initializing',$log=[]) : bool {
        $percent = round(++$this->ctr*$this->percent);
        return file_put_contents('../install_status.json','{ "stage": "'.$stage.'",  "step": "'.$step.'", "percent": '.(($percent > 100) ? 100 : $percent).', "log": "'.json_encode($log).'" }');        
    }    
    
    /**
     * Records a line to the report to be output at the end of the process
     * 
     * @param type $message
     * @return object
     */
    public function report($message) : object {
        $this->report[] = $message;
        return $this;
    }
    
    /**
     * Preps the installation by mapping global parameters to internal ones
     * 
     * @return bool
     */
    public function prep() : bool {
        $this->vars['purpose']  = ($this->vars['project']->namespace === 'humble') ? 'Contribute' : 'Development';
        $this->vars['email']    = $email  = isset($_POST['email'])            ? $_POST['email']           : $this->vars['project']->author;
        $this->vars['host']     = $host   = isset($_POST['dbhost'])           ? $_POST['dbhost']          : false;
        $this->vars['uid']      = $uid    = isset($_POST['userid'])           ? $_POST['userid']          : false;
        $this->vars['pwd']      = $pwd    = isset($_POST['password'])         ? $_POST['password']        : false;
        $this->vars['upwd']     = $upwd   = isset($_POST['pwd'])              ? $_POST['pwd']             : false;
        $this->vars['mongo']    = $mongo  = isset($_POST['mongo'])            ? $_POST['mongo']           : false;
        $this->vars['mongou']   = $mongou = isset($_POST['mongo_userid'])     ? $_POST['mongo_userid']    : false;
        $this->vars['mongop']   = $mongop = isset($_POST['mongo_password'])   ? $_POST['mongo_password']  : false;
        $this->vars['serial']   = $serial = isset($_POST['serial_number'])    ? $_POST['serial_number']   : false;
        $this->vars['db']       = $db     = isset($_POST['db'])               ? $_POST['db']              : false;
        $this->vars['cache']    = $cache  = isset($_POST['cache'])            ? $_POST['cache']           : false;
        $this->vars['redis']    = $redis  = strpos($cache,'6379');
        $this->vars['fname']    = $fname  = isset($_POST['firstname'])        ? $_POST['firstname']       : '';
        $this->vars['lname']    = $lname  = isset($_POST['lastname'])         ? $_POST['lastname']        : '';
        $this->vars['uname']    = $fname  = isset($_POST['username'])         ? $_POST['username']        : substr($fname,0,1).$lname;         
        $this->vars['use']      = $use    = isset($_POST['templater'])        ? $_POST['templater']       : 'Smarty';
        $this->vars['app']      = $app    = isset($_POST['app_name'])         ? $_POST['app_name']        : 'app';
        $this->vars['roles']    = $roles  = isset($_POST['roles'])            ? ($_POST['roles'] === 'Y') : false;
        $this->vars['enhanced'] = $eland  = isset($_POST['enhanced'])         ? ($_POST['enhanced'] === 'Y') : false;
        $this->vars['srch']     = $srch   = array('&&USERID&&','&&PASSWORD&&','&&DATABASE&&','&&HOST&&','&&MONGO&&','&&CACHE&&','&&MONGOUSER&&','&&MONGOPWD&&');
        $this->vars['repl']     = $repl   = array($uid,$pwd,$db,$host,$mongo,$cache,$mongou,$mongop);        
        return file_put_contents("../../Settings/".$this->vars['project']->namespace."/Settings.php",str_replace($srch,$repl,file_get_contents('Code/Framework/Humble/lib/sample/install/Settings.php')));        
    }
    
    /**
     * Allocate key installation objects
     * 
     * @return bool
     */
    public function init() : bool {
        $this->updater         = \Environment::updater();        
        $this->installer       = \Environment::installer();
        $this->modules         = \Environment::requiredModuleConfigurations();        
        $this->percent         = round(100/((count($this->modules)+2)*2));   
        @mkdir('../../Settings/'.$this->vars['project']->namespace,0775,true);
        @mkdir('images',0775,true);        
        return true;
    }    
    /**
     * Let's just register this badboy...
     * 
     * @return bool
     */
    public function registerApplication() : bool {
        $registration_data = [
            'serial_number' => $this->vars['serial'],
            'first_name'    => $this->vars['fname'],
            'last_name'     => $this->vars['lname'],
            'email'         => $this->vars['email'],
            'project'       => $this->vars['project']->project_name,
            'project_url'   => $this->vars['project']->project_url,
            'factory_name'  => $this->vars['project']->factory_name
        ];
        $this->vars['response'] = file_get_contents($this->vars['project']->framework_url.'/account/registration/activation',false,stream_context_create(['http'=>['method'=>'POST','header'=>'Content-type: application/json' ,'content'=>json_encode($registration_data)]]));
        return true;  // instead return true if they get something back
    }
    
    /**
     * Run the installation process on each core framework module
     * 
     * @return bool
     */
    public function install() : bool {
        $continue = true;
        foreach ($this->modules as $idx => $etc) {
            $this->postUpdate('Installing','Installing '.$etc);
            $this->report('###########################################'."\n");
            $this->report('Installing '.$etc."\n");
            $this->report('###########################################'."\n\n");
            $continue && $this->installer->install($etc);
        }        
        return $continue;
    }
    
    /**
     * Runs the updater on each core framework module
     * 
     * @return bool
     */
    public function update() : bool {
        $continue = true;
        foreach ($this->modules as $idx => $etc) {
            $this->postUpdate('Updating','Updating '.$etc);
            $this->report('###########################################'."\n");
            $this->report('Updating '.$etc."\n");
            $this->report('###########################################'."\n\n");
            $continue && $this->updater->update($etc);
        }
        return $continue;        
    }
    
    /**
     * Creates the main module for something... not sure
     * 
     * @return bool
     */
    public function create() : bool {
        $result = true; $output     = []; $rc = -99;
        if ($this->vars['purpose'] !== 'Contribute') {
            $this->report('Creating Main Module'."\n");
            $landing_page   = \Environment::getProject('landing_page');
            $location       = str_replace(["\r","\n","\m"],['','',''],((strncasecmp(PHP_OS, 'WIN', 3) === 0)) ? `where php.exe` : `which php`);
            $cmd            = $location.' CLI.php --b namespace='.$this->vars['project']->namespace.' package='.$this->vars['project']->package.' module='.$this->vars['project']->module. ' email='.$this->vars['project']->author.' main_module=true';
            $this->report("\nExecuting: ".$cmd."\n\n");
            exec($cmd,$output,$rc);
            $result = $result && ($rc === 0);
            $this->report("Creation Return Code: ".$rc."\nOuput Follows\n");
            foreach ($output as $row) {
                $this->report($row."\n");
            }
            if ($result) {
                if (!$remote     = json_decode(file_get_contents($this->vars['project']->framework_url.'/distro/version'))) {
                    die('Could not get current version number of the framework, check connectivity issues'."\n");
                }    
                $srch = ['{$name}','{$version}','{$serial_number}','{$enabled}','{$polling}','{$interval}','{$installer}','{$quiescing}','{$SSO}','{$authorized}','{$idp}','{$caching}','{$support_name}','{$support_email}'];
                $repl = [$this->vars['project']->project_name,$remote->version,$this->vars['project']->serial_number,'1','0','15','1','0','0','0','','1',$this->vars['project']->name,$this->vars['project']->author];
                @mkdir('Code/'.$this->vars['project']->package.'/'.$this->vars['project']->module.'/etc/',0775,true);
                file_put_contents('Code/'.$this->vars['project']->package.'/'.$this->vars['project']->module.'/etc/application.xml',str_replace($srch,$repl,file_get_contents('Code/Framework/Humble/lib/sample/install/etc/application.xml')));   
                $cmd            = $location.' CLI.php --i ns='.$this->vars['project']->namespace.' etc=Code/'.$this->vars['project']->package.'/'.$this->vars['project']->module.'/etc/config.xml';
                exec($cmd,$output,$rc);
                $result = $result && ($rc === 0);
                $this->report("\nExecuting: ".$cmd."\n\n");
                $this->report("Installation Return Code: ".$rc."\nOuput Follows\n");
                foreach ($output as $result) {
                    $this->report($row."\n");
                }  
                if ($result) {
                    $cmd            = $location.' CLI.php --e ns='.$this->vars['project']->namespace;
                    $this->report("\nEnabling Executing: ".$cmd."\n\n");
                    exec($cmd,$output,$rc);
                    $result = $result && ($rc === 0);
                    $this->report("Return Code: ".$rc."\nOuput Follows\n");
                    foreach ($output as $row) {
                        $this->report($row."\n");
                    }
                }
            }
        }
        return $result;
    }
    
    /**
     * If REDIS was selected as the primary cache engine, uncomments a line in the constants file
     * 
     * @return bool
     */
    public function redisUpdate() : bool {
        $result = true;
        if (($this->vars['redis']) && (file_exists($custom = 'Code/'.$this->vars['project']->package.'/'.$this->vars['project']->module.'/etc/Constants.php'))) {  //You chose REDIS for cache, so going to uncomment out the line in the Custom.php file
            foreach ($lines = explode("\n",$custom) as $idx => $line) {
                if (strpos($line,'$USE_REDIS') && (substr($line,0,2)=='//')) {
                    $lines[$idx] = substr($line,2);
                }
            }
            $result = file_put_contents($custom,implode("\n",$lines));
        }
        return $result;
    }
    
    /**
     * Registers initial user
     * 
     * @return bool
     */
    public function registerUser() : bool {
        if ($this->vars['purpose'] === 'Contribute') {
            \Humble::entity('humble/users')->createUserEntities();              //Clone user tables from admin table
            $this->updater->update('Code/Framework/Humble/etc/config.xml');     //Register new tables
            $this->user_id = \Humble::entity('humble/users')->newUser($this->vars['uname'],MD5($this->vars['upwd']),$this->vars['fname'],$this->vars['lname'],$this->vars['email']);
        } else {
            $this->user_id = \Humble::entity('default/users')->newUser($this->vars['uname'],MD5($this->vars['upwd'],$this->vars['fname'],$this->vars['lname'],$this->vars['email']));        
        }
        return ($this->user_id != false);
    }
    
    /**
     * Registers first user also as administrator
     * 
     * @return bool
     */
    public function registerAdministrator() : bool {
        $this->admin_id = \Humble::entity('admin/users')->newUser($this->vars['username'],MD5($this->vars['upwd']),$this->vars['fname'],$this->vars['lname'],$this->vars['email']);
        return ($this->admin_id != false);
    }
    
    /*
     * Need to do something with this
     */
    public function createRolesAndRelationships() : bool {
        $tbl = <<<TBL
/*Table structure for table `humble_roles` */

CREATE TABLE `humble_roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `role` char(32) DEFAULT NULL,
  `modified` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `role` (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
    
CREATE TABLE `humble_user_roles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `role_id` int(11) DEFAULT NULL,
  `modified` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `user_id` (`user_id`,`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1;
                
TBL;
        return true;
    }
    /**
     * Returns true if both users have been created
     * 
     * @return bool
     */
    public function usersCreated() : bool {
        return $this->admin_id && $this->user_id;
    }
    
    /**
     * Attempts to create the default admin application if this is a 'Development' installation
     * 
     * @return bool
     */
    public function adminApp() : bool {
        $rc = 0;
        if ($this->vars['purpose'] !== 'Contribute') {        
            $cmd = 'php CLI.php --admin-apps ns='.$this->vars['project']->namespace.' nm='.$this->vars['app'];
            postUpdate('Creating Admin App');
            exec($cmd,$results,$rc);
        }
        return ($rc === 0);
    }
    
    /**
     * Tailors the individual application
     * 
     * @return bool
     */
    public function tailor() : bool {
        if ($this->vars['purpose'] !== 'Contribute') {
            $install_manager = \Humble::model('humble/manager');        
            $install_manager->tailorSystem($this->vars['project']);             //We are going to have to copy a model and a controller into the new module to handle logging in        
            $install_manager->setAdminId($this->admin_id)->setDescription('Homepage Controller')->setActionDescription('The Home Page')->createLandingPage($this->vars);            
        }
        return true;
    }
    
    /**
     * Attempts to create the command line scripts for the application and cleans up the ones used during installation
     * 
     * @return bool
     */
    public function drivers() : bool {
        print('Attempting to create drivers'."\n");
        $linux_sh = strtolower((string)$this->vars['project']->factory_name);
        @copy('humble.bat',strtolower((string)$this->vars['project']->factory_name).'.bat');
        @copy('humble',$linux_sh);
        @chmod($linux_sh,0775);
        $x = (file_exists('../Humble.php')) ? @unlink('../Humble.php') : '';
        $x = (file_exists('../humble.bat')) ? @unlink('../humble.bat') : '';
        $x = (file_exists('Humble.bat'))    ? @unlink('Humble.bat') : '';
        $x = (file_exists('../humble'))     ? @unlink('../humble') : '';
        $x = (file_exists('humble'))        ? @unlink('humble') : '';
        file_put_contents($linux_sh,str_replace("\r","",file_get_contents($linux_sh)));
        if (file_exists('../.htaccess')) {
            $parts  = explode('/',$this->vars['project']->landing_page);
            $srch   = ['&&NAMESPACE&&','&&PACKAGE&&','&&MODULE&&','&&CONTROLLER&&','&&PAGE&&'];
            $repl   = [$this->vars['project']->namespace,$this->vars['project']->package,$this->vars['project']->module,$parts[2],$parts[3]];
            file_put_contents('../.htaccess',str_replace($srch,$repl,file_get_contents('../.htaccess')));
        }
        print("done with creating drivers\n\n");        
    }
    
    /**
     * Let's run the update one more time on the main module... just 'cause
     * 
     * @return bool
     */
    public function updateMainModule() : bool {
        return $this->updater->update('Code/'.$this->vars['project']->package.'/'.$this->vars['project']->module.'/etc/config.xml');
    }
    
    /**
     * Let's finish the installation
     * 
     * @return bool
     */
    public function finalize() : bool {
        if (!$this->usersCreated()) {
            $results = ob_get_flush();
            file_put_contents('install_failed.txt',$results);
            print('<pre>'.$results."\n\n");
            foreach ($this->report as $row) {
                print($row."\n");
            }
            die('Install did not complete, no user was created'."\n");
        }         
        session_start();
        $_SESSION['uid'] = $this->user_id;
        $this->installer->disable();                                            //Disabling the installer to prevent accidental re-run        
        chdir('..');        
        @unlink('install_status.json');
        print($this->exit);
        return file_put_contents('install.log',implode("\n",$this->report));
    }
    
    /**
     * There's been an error, so let us clean things up
     * 
     * @return bool
     */
    public function cleanup() : bool {

            //maybe do something else?

        return true;
    }
 
    public function __destruct() {
        foreach ($this->report as $row) {
            print($row."\n");
        }
    }
}
