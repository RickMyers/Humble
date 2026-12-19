<?php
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
    
    private array $vars         = [];
    private array $report       = [];
    private       $updater      = null;
    private       $installer    = null;
    private array $modules      = [];
    private float $percent      = 0.0;
    private int   $ctr          = 0;
    private int   $admin_id     = 0;
    
    /**
     * Let's just do a couple of basic things
     */
    public function __construct($project) {
        $this->vars['project'] = $project;
        $this->installer       = \Environment::getInstaller();                  //change these to non 'get' methods
        $this->updater         = \Environment::getUpdater();
        $this->modules         = \Environment::getRequiredModuleConfigurations();        
        $this->percent         = round(100/((count($this->modules)+2)*2));   
        @mkdir('../Settings/'.$this->vars['project']->namespace,0775,true);
        @mkdir('images',0775,true);        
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
    protected function report($message) : object {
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
        $this->vars['use']      = $use    = isset($_POST['templater'])        ? $_POST['templater']       : 'Smarty';
        $this->vars['app']      = $app    = isset($_POST['app_name'])         ? $_POST['app_name']        : 'app';
        $this->vars['srch']     = $srch   = array('&&USERID&&','&&PASSWORD&&','&&DATABASE&&','&&HOST&&','&&MONGO&&','&&CACHE&&','&&MONGOUSER&&','&&MONGOPWD&&');
        $this->vars['repl']     = $repl   = array($uid,$pwd,$db,$host,$mongo,$cache,$mongou,$mongop);        
        return file_put_contents("../Settings/".$this->vars['project']->namespace."/Settings.php",str_replace($srch,$repl,file_get_contents('app/Code/Framework/Humble/lib/sample/install/Settings.php')));        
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
            $this->postUpdate('Installing','Installing '.$etc,(++$step*$percent),$log);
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
        foreach ($modules as $idx => $etc) {
            postUpdate('Updating','Updating '.$etc,(++$step*$percent));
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
        $result = true;
        if ($this->vars['purpose'] !== 'Contribute') {
            $this->report('Creating Main Module'."\n");
            $landing_page   = \Environment::getProject('landing_page');
            $location       = str_replace(["\r","\n","\m"],['','',''],((strncasecmp(PHP_OS, 'WIN', 3) === 0)) ? `where php.exe` : `which php`);
            $cmd            = $location.' CLI.php --b namespace='.$this->vars['project']->namespace.' package='.$this->vars['project']->package.' module='.$this->vars['project']->module. ' email='.$this->vars['project']->author.' main_module=true';
            $this->report("\nExecuting: ".$cmd."\n\n");
            $output     = []; $rc = -99;
            exec($cmd,$output,$rc);
            $result = $result && ($rc === 0);
            $this->report("Return Code: ".$rc."\nOuput Follows\n");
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
                $this->report("Return Code: ".$rc."\nOuput Follows\n");
                foreach ($output as $result) {
                    $this->report($row."\n");
                }  
                if ($result) {
                    $cmd            = $location.' CLI.php --e ns='.$this->vars['project']->namespace;
                    $this->report("\nExecuting: ".$cmd."\n\n");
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
     * Registers initial user
     * 
     * @return bool
     */
    public function registerUser() : bool {
        return true;
    }
    
    /**
     * Registers first user also as administrator
     * 
     * @return bool
     */
    public function registerAdministrator() : bool {
        return $this->admin_id = \Humble::entity('admin/users')->newUser($this->vars['username'],MD5($this->vars['upwd']),$this->vars['fname'],$this->vars['lname'],$this->vars['email']);
    }
    
    /**
     * Tailors the individual application
     * 
     * @return bool
     */
    public function tailor() : bool {
        if ($this->vars['purpose'] !== 'Contribute') {
            $install_manager = \Humble::model('humble/manager');        
            $install_manager->tailorSystem($project);                               //We are going to have to copy a model and a controller into the new module to handle logging in        
            $install_manager->setAdminId($admin_id)->setDescription('Homepage Controller')->setActionDescription('The Home Page')->createLandingPage($project);            
        }
        return true;
    }
    
    /**
     * Let's finish the installation
     * 
     * @return bool
     */
    public function finalize() : bool {
        chdir('..');
        foreach ($report as $line) {
            print($line."\n");
        }
        return file_put_contents('install.log',implode("\n",$report));
    }
    
    /**
     * There's been an error, so let us clean things up
     * 
     * @return bool
     */
    public function cleanup() : bool {
        if ($this->finalize()) {
            //maybe do something else?
        };
        return true;
    }
    
}
