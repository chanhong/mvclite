<?php

/*
 * To change this license header, choose License Headers in Project Properties.
 * To change this template file, choose Tools | Templates
 * and open the template in the editor.
 */

/**
 * Description of class
 *
 * @author chanhong
 */
namespace MvcLite;
use PdoLite\PdoLite;
use MvcLite\Interfaces\IPdoConnectionFactory;
use MvcLite\Interfaces\IRowQuery;
use MvcLite\Interfaces\IRowCommand;
use MvcLite\Interfaces\IRowSchema;
use MvcLite\Interfaces\ISessionStore;
use MvcLite\Interfaces\IPasswordRehasher;

defined('_MVCLite') or die('Direct Access to this location is not allowed.');

class CCore
{

    // -------------------------------------------------------------------------
    // Static (shared) properties — unchanged
    // -------------------------------------------------------------------------

    public static $_rows;
    public static $_Nv;
    public static $_usr;
    public static $_usrs;
    public static $_uprf;
    public static $_Err;
    public static $_tg;
    public static $_cfg;
    public static $_stg;
    public static $_action;
    public static $_profile;
    public static $_usrInfo;
    public static $_eflag;
    public static $loginUrl = '?login'; // Where to direct users to login
    static $LoggedIn;

    // -------------------------------------------------------------------------
    // DI Container — set once at application boot via CCore::setContainer()
    // -------------------------------------------------------------------------
    private static CContainer $container;
    private ?CContainer $di = null;

    /**
     * Call this in your front controller / index.php before anything else.
     *
     * Example:
     *   $c = new \MvcLite\Container();
     *   $c->singleton('db',     fn() => new \PdoLite\PdoLite());
     *   $c->singleton('util',   fn() => new \MvcLite\CUtil());
     *   $c->singleton('helper', fn() => new \MvcLite\CHtml());
     *   $c->singleton('auth',   fn() => \MvcLite\CAuth::getAuth('MvcLiteSALT'));
     *   $c->singleton('error',  fn() => \MvcLite\CError::getError());
     *   \MvcLite\CCore::setContainer($c);
     */
    public static function setContainer(CContainer $c): void
    {
        self::$container = $c;
    }

    public static function hasContainer(): bool
    {
        return isset(self::$container);
    }

    public static function getContainer(): CContainer
    {
        if (!isset(self::$container)) {
            throw new \RuntimeException('CCore:: container has not been set. Call CCore::setContainer() at boot.');
        }
        return self::$container;
    }

    public static function getSessionStore(): ISessionStore
    {
        if (self::hasContainer() && self::$container->has(ISessionStore::class)) {
            return self::$container->make(ISessionStore::class);
        }

        return new PhpSessionStore();
    }

    // -------------------------------------------------------------------------
    // Instance properties — unchanged
    // -------------------------------------------------------------------------
    public $cfg;
    public $stg;

    public $retUrl;
    public $Auth;
    public $Error;
    public $ut;
    public $h;
    public $db;
    protected IRowQuery $rowQuery;
    protected IRowCommand $rowCommand;
    protected IRowSchema $rowSchema;
    protected ?ISessionStore $session = null;
    public $meTable;

    protected $_view_data = [];
    public $model;
    public $controller;
    public $widget;

    protected $get;
    protected $post;
    public $_request;
    protected $server;
    public $view_ext = 'php';
    public $layout;
    public $appsFolder;
    public $viewFolder;
    public $widgetFolder;
    public $vendorFolder;
    public $publicFolder;
    public $layoutsFolder;
    protected $_class_path;
    protected $pageTitle = [];
    protected $meta = [];
    protected $arr = [];
    protected $javascripts = [];
    protected $stylesheets = [];
    protected $styleless = [];
    public $className;

    // -------------------------------------------------------------------------
    // Constructor — dependencies are now injected; container is the fallback;
    // raw "new" instantiation is the last resort so nothing breaks today.
    // -------------------------------------------------------------------------
    /*
    $ref = new ReflectionClass($className);
$params = $ref->getConstructor()->getParameters();

$args = [];
foreach ($params as $param) {
    $type = $param->getType()->getName(); // e.g. "PdoLite", "CUtil"
    $args[] = $this->get($type);          // resolve from bindings
}

return $ref->newInstanceArgs($args);

see public\index.php step 5-8
              */
    public function __construct(
        ?PdoLite $db = null,
        ?CUtil $ut = null,
        ?CHtml $h = null,
        mixed $auth = null,
        mixed $error = null,
        mixed $cfg = null,
        mixed $stg = null,
        ?CContainer $container = null,
        ?IRowQuery $rowQuery = null,
        ?IRowCommand $rowCommand = null,
        ?IRowSchema $rowSchema = null,
        ?ISessionStore $session = null
    ) {
        $this->di = $container ?? self::$container ?? null;
        CHtml::$_lineBreak = true;

        $this->db = $db ?? $this->resolve('db', fn() => new PdoLite());
        $this->ut = $ut ?? $this->resolve('util', fn() => new CUtil());
        $this->h = $h ?? $this->resolve('helper', fn() => new CHtml());
        $this->Auth = $auth ?? $this->resolve('auth', fn() => CAuth::getAuth('MvcLiteSALT'));
        $this->Error = $error ?? $this->resolve('error', fn() => CError::getError());

        $this->cfg = $cfg ?? $this->resolve('cfg', fn() => new CConfig());
        $this->stg = $stg ?? $this->resolve('stg', fn() => new CSetting());
        $connections = $this->resolve(
            IPdoConnectionFactory::class,
            fn() => new PdoConnectionFactory(
                $this->cfg instanceof CConfig ? $this->cfg : new CConfig(),
                $this->stg instanceof CSetting ? $this->stg : new CSetting()
            )
        );
        $this->rowQuery = $rowQuery ?? $this->resolve(
            IRowQuery::class,
            fn() => new PdoRowQuery($connections)
        );
        $this->rowCommand = $rowCommand ?? $this->resolve(
            IRowCommand::class,
            fn() => new PdoRowCommand($connections)
        );
        $this->rowSchema = $rowSchema ?? $this->resolve(
            IRowSchema::class,
            fn() => new PdoRowSchema($connections)
        );
        $this->session = $session ?? $this->resolve(
            ISessionStore::class,
            fn() => new PhpSessionStore()
        );


        $this->get = $_GET;
        $this->post = $_POST;
        $this->_request = $_REQUEST;
        $this->server = $_SERVER;

        if ($this->className === null) {
            $this->className = get_class($this);
        }

        $this->_class_path = strtolower((new \ReflectionClass($this))->getShortName()); // "ClassName" — getShortName() works in PHP 8.x

// NO        (!empty($_REQUEST['r'])) ? $this->retUrl = $_REQUEST['r'] : $this->retUrl = '?';

$r = (string)($this->_request['r'] ?? '');
$this->retUrl = preg_match('~^(\?|/(?![/\\\\]))~', $r) ? $r : '?';        
    }

    /**
     * Resolve a service: try the container first, fall back to $default factory.
     * This means all existing controllers work with zero changes even before
     * the container is registered.
     */
    private function resolve(string $id, callable $default): mixed
    {
        if ($this->di !== null && $this->di->has($id)) {
            return $this->di->make($id);
        }
        return $default();
    }

    protected function sessionStore(): ISessionStore
    {
        return $this->session ??= new PhpSessionStore();
    }

    protected function makeClass(string $className, array $arguments = []): object
    {
        if ($this->di !== null) {
            return $arguments === []
                ? $this->di->make($className)
                : $this->di->makeWith($className, $arguments);
        }

        if (!class_exists($className)) {
            throw new \RuntimeException("Cannot instantiate unknown class '$className'.");
        }

        $reflection = new \ReflectionClass($className);
        return $reflection->newInstanceArgs($arguments);
    }

    // -------------------------------------------------------------------------
    // Static helpers — unchanged
    // -------------------------------------------------------------------------

    protected static function shortClass(string $fqcn): string
    {
        return substr(strrchr($fqcn, '\\'), 1) ?: $fqcn; // same as (new ReflectionClass(...))->getShortName()
    }

    public static function debug($iVar, $iStr = '', $iFormat = '')
    {
        return CDebug::debug($iVar, $iStr, $iFormat); // show if _MVCDebug == true
    }

    public static function cleanStr($iStr, $iType = "txt", $rChar = "")
    {
        return CUtil::cleanStr($iStr, $iType, $rChar);
    }

    public static function _Logout() // Action->logout()?
    {
      CUtil::Cookie_Usr();
      CCore::ClearUser();
      CUtil::Add2SessVar("feedback", "You are logoff!");
    }

    public static function redirect2Url($ret2URL = null)
    {
        if (is_null($ret2URL)) {
            $ret2URL = $_SERVER['PHP_SELF']; // homepage with index.php
        }
        header('Location: ' . $ret2URL);
        exit;
    }

    public function csrfToken(): string
    {
        $session = $this->sessionStore();
        $token = $session->get('_csrf_token');
        if (!is_string($token) || strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            $session->set('_csrf_token', $token);
        }

        return $token;
    }

    public function hasValidCsrfPost(): bool
    {
        $submittedToken = $_POST['_csrf_token'] ?? null;
        $sessionToken = $this->sessionStore()->get('_csrf_token');

        return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST'
            && is_string($submittedToken)
            && is_string($sessionToken)
            && $sessionToken !== ''
            && hash_equals($sessionToken, $submittedToken);
    }

    public static function pln($iVar, $iStr = '', $iFormat = 'br')
    {
        print CUtil::debug($iVar, $iStr, $iFormat);
    }

    public static function MeViewPath()
    {
      $me = CCore::qs2nvWithDefaultValue(); // this url
      $meUrl = CSetting::get("viewpath") . "/" . $me["t"];
      return CUtil::v2BasePath($meUrl);
/*
    //     NameValueCollection me = CUtils.qs2nv(); // this url
      NameValueCollection me = CCore.qs2nvWithDefaultValue(); // this url
      string meUrl = getAppTxt("viewpath") + "/" + me["t"];
      return CUtils.v2BasePath(meUrl);
      */
    }

        public static function _DbEnv(string $dbCfgName = "dbprod") // default to main db
    {
      return $dbCfgName . self::getAppTxt("env");
    }

    // -------------------------------------------------------------------------
    // Instance methods — unchanged
    // -------------------------------------------------------------------------

    public function getUser($usrname, $meTable)
    {
        if (!is_scalar($usrname) || (string) $usrname === '') {
            return null;
        }

        $table = $this->quoteIdentifierPath((string) $meTable);
        $rows = $this->fetchRowsByQuery("SELECT * FROM $table WHERE username = ?", [(string) $usrname]);
        return $rows[0] ?? null;
    }

    protected function fetchRowsByQuery(string $query, array $params): array
    {
        return $this->rowQuery->fetchAll($query, $params);
    }

    protected function executeCommand(string $query, array $params): int
    {
        return $this->rowCommand->execute($query, $params);
    }

    /**
     * Keep only fields present in the selected table, preserving database casing.
     *
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    protected function filterFieldsBySchema(string $table, array $fields): array
    {
        $columns = [];
        foreach (array_keys($this->getTableColumns($table)) as $column) {
            $columns[strtolower($column)] = $column;
        }

        $filtered = [];
        foreach ($fields as $field => $value) {
            $column = $columns[strtolower((string) $field)] ?? null;
            if ($column !== null) {
                $filtered[$column] = $value;
            }
        }

        return $filtered;
    }

    /**
     * @return array<string, string>
     */
    protected function getTableColumns(string $table): array
    {
        return $this->rowSchema->columns($table);
    }

    protected function quoteIdentifierPath(string $identifier): string
    {
        $parts = explode('.', $identifier);
        foreach ($parts as $part) {
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $part)) {
                throw new \InvalidArgumentException('Invalid SQL identifier.');
            }
        }

        return implode('.', array_map(static fn(string $part): string => '[' . $part . ']', $parts));
    }

    /**
     * Authenticate against a row selected by equality criteria.
     *
     * Criteria keys are column names and values are always bound as parameters;
     * callers must not pass a raw SQL WHERE clause.
     *
     * @param array<string, scalar|null> $criteria
     */
    public function dbIsAuthorized($validate, array $criteria, string $meTable)
    {
        if (empty($validate) || $criteria === [] || $meTable === '') {
            return null;
        }

        $conditions = [];
        $parameters = [];
        foreach ($criteria as $column => $value) {
            if (!is_string($column) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $column)) {
                throw new \InvalidArgumentException('Invalid authorization criteria column.');
            }
            if ($value !== null && !is_scalar($value)) {
                throw new \InvalidArgumentException('Authorization criteria values must be scalar or null.');
            }

            $quotedColumn = $this->quoteIdentifierPath($column);
            $conditions[] = $value === null ? "$quotedColumn IS NULL" : "$quotedColumn = ?";
            if ($value !== null) {
                $parameters[] = $value;
            }
        }

        $table = $this->quoteIdentifierPath($meTable);
        $this->Auth->logout();
        $rows = $this->fetchRowsByQuery(
            'SELECT * FROM ' . $table . ' WHERE ' . implode(' AND ', $conditions),
            $parameters
        );
        $userRow = $rows[0] ?? null;
        if ($userRow === null) {
            return null;
        }
        if ($this->Auth->login($validate, $userRow) <> null) {
            return $userRow;
        }

        return null;
    }
    public static function SetView(string $sView, string $sTask = "")
    {
        $ret = "";
        $vPath = CSetting::get(("viewpath"));
        if ($sTask != "") {
            $vPath = $vPath . "/" . $sTask;
        }

        $fname = $vPath . "/" . $sView . CSetting::get(("viewext"));
        $fullFilePath = CFiles::RealFilePath($fname);
        if (file_exists($fullFilePath)) {
            $ret = $fname;
        }
        return $ret;
    }

    public static function getAppTxt(string $fb = "fbdmsg", string $lower = ""): string
    {
        $ret = CCore::$_cfg['app'][$fb]
            ?? CCore::$_cfg['info'][$fb]
            ?? CCore::$_cfg[$fb]          // top-level cfg key
            ?? CCore::$_stg[$fb]          // top-level stg key (logintype, weblogin etc.)
            ?? "";

        // unwrap single-element arrays from legacy format ["web"] → "web"
        if (is_array($ret)) {
            $ret = $ret[0] ?? "";
        }

        if (!CString::IsEmpty($lower)) {
            $ret = strtolower($ret);
        }
        //pln($ret, "getAppTxt-$fb");
        return $ret;
    }
    public static function qs2nvWithDefaultValue()
    {
        $tak = CSetting::get('takey'); // split , to array // Passing null to parameter #1 ($string)
        $kArray = explode(',',$tak) ?? []; // split , to array
        $defCtrl = strtolower(CSetting::get('defctrl')); //Passing null to parameter #1 ($string)
        $defView = strtolower(CSetting::get('defview')); //Passing null to parameter #1 ($string)
        $qsa = CUtil::qs2nv();

        if ($qsa != null) {
            if ($qsa[$kArray[0]] != null) // task
            {
                $qsa[$kArray[0]] = strtolower($qsa[$kArray[0]]);
            }
            if (isset($qsa[$kArray[1]])) // action
            {
                $qsa[$kArray[1]] = strtolower($qsa[$kArray[1]]);
            }
        } else {
            $nv = [];
            // set default controller and view
            $nv[$kArray[0]] = $defCtrl; // task
            $nv[$kArray[1]] = $defView; // action
            $qsa = $nv;
        }

        // if no value set the default 
        if ($qsa[$kArray[0]] == null) // task
        {
            $qsa[$kArray[0]] = $defCtrl;
        }
        if (isset($qsa[$kArray[1]]) && $qsa[$kArray[1]] == null) // action
        {
            $qsa[$kArray[1]] = $defView;
        }
//        pln($qsa, "qs2nvWithDefaultValue");
        return $qsa;
    }
    public static function getSelectedViewSet()
    {
        $selCtrl = strtolower(CSetting::get(("selctrl")));
        //                pln($selCtrl, "getSelectedViewSet-selctrl-return");
        return $selCtrl;
    }


    public static function IsLoginedUser()
    {
        return CUtil::getSessTxt("usrname");
    }
    public static function GetUsrName()
    {
        $ret = CUtil::getSessTxt("usrname"); // use session instead of static _usr
        //      CMsg::_msg($ret, "GetUsrName-b");

        // _usr set at login old code, for ref
        static::$_usr = CUtil::getSessNv("uinfo"); // use session instead of static _usr
        if (isset(CCore::$_usr["usrname"]) && CCore::$_usr != null && !CString::IsEmpty(CCore::$_usr["usrname"])) {
            $ret = CCore::$_usr["usrname"];
        }
        ;
        //     CMsg::_msg($ret, "GetUsrName-a");
        return $ret;
    }
    // =============================================
// ClearUser
// =============================================
    public static function ClearUser()
    {
        // Do NOT use session_destroy() or session_unset() if you still need debug messages
        $session = self::getSessionStore();
        foreach (['usrname', 'usrgroup', 'usrentity', 'uinfo', 'loggedin', 'uinfotxt'] as $key) {
            $session->remove($key);
        }
        // unset($_SESSION['_uprf']);   // commented in original

        CCore::$_cfg['logoff'] = '';   // reset
        CCore::$_uprf = null;
        CCore::$_usr = null;
        CCore::$_usrs = null;
    }
    public static function CLogin($frm)
    {
        $session = self::getSessionStore();
        $ret = false;
        $msg = "Please login!";
        $app = "";
        $usrname = "";
        $usrentity = "";
        $loginType = "";
        $pw = "";
        //      CMsg::_dmsg($frm, "_Login-frm");
        CUtil::Cookie_Usr(); // clear cookie
        self::ClearUser();

        if ($frm != null && count($frm) > 0 && CString::IsEmpty($frm["logintype"]) == false) {
            //        CUtil::Add2SessVar("feedback", "");
            $app = $frm["appid"];
            $usrname = $frm["user_name"];
            $usrentity = (isset($frm["uentity"]) && $frm["uentity"] != null && strlen($frm["uentity"]) > 0) ? $frm["uentity"] : "";
            $pw = $frm["password"];
            $loginType = strtolower($frm["logintype"]);
            CSecs::setUserLoginInfo($app, $usrname, $usrentity); // set _usr 
            $_usr = CUtil::getSessNv("uinfo"); // use session instead

            CMsg::_dmsg($_usr, "_Login");
            if (
                $_usr != null && CString::IsEmpty($_usr["usrname"]) == false
                //          && $usrname == $_usr["usrname"] // why?
            ) {
                if ($loginType == "web" && CString::IsEmpty($pw) == false) {
                    $storedPassword = (string) ($_usr["usrpw"] ?? '');
                    $isLegacyMd5 = preg_match('/^[a-f0-9]{32}$/iD', $storedPassword) === 1;
                    /*
                    CMsg::_dprt($hash, "hash");
                    CMsg::_dprt($_usr["usrpw"], "usrhash");
                    CMsg::_dmsg($pw, "pw");
                    CMsg::_dmsg($hash, "hash");
                    CMsg::_dmsg($_usr["usrpw"], "usrpw");
         */
                    if ($isLegacyMd5
                        ? hash_equals(strtolower($storedPassword), CSecs::GetMd5Hash($pw))
                        : ($storedPassword !== '' && password_verify($pw, $storedPassword))) {
                        $_usr["litype"] = $loginType;
                        //              CMsg::_dmsg($_usr, "login-web");
                        $ret = true;
                    } else {
                        //              CMsg::_dprt((NameValueCollection)_usr, "_Login-_usrFailed");
                        CMsg::_dmsg($_usr, "login-web-hash failed");
                        CUtil::Add2SessVar("alert", "Failed password validation!");
                    }
                } else if ($loginType == "win" && CString::IsEmpty($pw)) {
                    if ($usrname == CSecs::winUser()) {
                        $_usr["litype"] = $loginType;
                        //              CMsg::_dmsg($_usr, "login-win");
                        $ret = true;
                    }
                }
            }

            if ($ret == true) {
                if (strcasecmp((string) $app, 'jv') === 0
                    && $loginType === 'web'
                    && $isLegacyMd5
                    && self::hasContainer()
                    && self::getContainer()->has(IPasswordRehasher::class)) {
                    self::getContainer()->make(IPasswordRehasher::class)->rehashLegacyPassword(
                        (string) $usrname,
                        (string) $pw,
                        'dbejv'
                    );
                }
                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_regenerate_id(true);
                }
                $loggedin = CSecs::setUsrInfoText();
                $msg = "You are login as " . $loggedin; // this set the variable for a successful login
                $_usr['level'] = $_usr['usrgroup'];
                $_usr['level'] = $_usr['usrgroup'];   // patch for PHP users login access
                $session->set('uinfo', $_usr);
                $session->set('loggedin', $loggedin); // also set loggedin in session for consistency and future checks
                CSecs::recordSessionUsrsInfo($_usr);
                static::$_usr["loggedin"] = $loggedin; // set loggedin for the current user session
                CMsg::_dmsg($_usr, $msg);
                CUtil::Add2SessVar("feedback", $msg);
            }
            if ($ret !== true) {
                self::ClearUser();
            }
        } else {
            CUtil::Add2SessVar("alert", $msg);
        }
        return $ret;
    }

    /**
     * Legacy name used by the converted C# login views.
     */
    public static function _Login($frm): bool
    {
        return self::CLogin(is_array($frm) ? $frm : []);
    }

}
