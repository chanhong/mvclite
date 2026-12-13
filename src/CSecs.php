<?php

namespace MvcLite;

// use SelectPdf;
use Exception;
use stdClass;

/**
 * CSecs class translated from C#
 */
class CSecs extends CCore
{
    /**
     * @var string
     */
    public $Title;

    /**
     * Preserves logic for checking if web login is allowed
     * @return bool
     */
    public static function IsWebloginAllowed()
    {
        $ret = false;
        $webloginList = CSetting::get("weblogin");
        // CMsg::_msg($webloginList, "web");
        $usrname = self::winUser();
        if (CUtil::isEqInList($usrname, $webloginList, '|') == true || CSetting::get("logintype") == "web") {
            // CMsg::_msg($usrname, "webusr");
            $ret = true; // is winuser also allow weblogin
        }
        return $ret;
    }

    /**
     * Checks if current user is an integrity user
     * @return bool
     */
    public static function isIntrgUser()
    {
        $ret = false;
        $usrname = self::winUser();
        $usrgrp = self::getUserGroup($usrname);

        //        CMsg::_msg($usrname . "-" . $usrgrp, "isIntrgUser");
        // CMsg::_msg(static::$_usr, "_usr");

        if ($usrname != "" && $usrgrp != null && strlen($usrgrp) > 0) {
            //            CMsg::_msg(static::$_usr, "isIntrgUser");
            $ret = true;
        }
        return $ret;
    }

    /**
     * Checks if user is not authorized
     * @return bool
     */
    public static function IsNotAuthorized()
    {
        $ret = false;
        CMsg::_msg(static::$_usr, "IsNotAuthorized");
        if (self::IsWebloginAllowed() == false && self::isIntrgUser() == false) {
            $ret = true;
        }
        return $ret;
    }

    /**
     * Checks if user is authorized
     * @return bool
     */
    public static function IsAuthorized()
    {
        $ret = false;
        CMsg::_msg(static::$_usr, "IsAuthorized");
        if (self::IsWebloginAllowed() == true || self::isIntrgUser() == true) {
            $ret = true;
        }
        return $ret;
    }


    /**
     * Windows/SSO user ID without domain or email suffix.
     *   AMC\jane    -> jane
     *   jane@uw.edu -> jane
     *   jane        -> jane
     *   (unset)     -> ""
     */
    public static function winUser()
    {
        $logon = $_SERVER['LOGON_USER'] ?? '';
        if (CString::IsEmpty($logon)) {
            return '';
        }
        $parts = explode("\\", $logon);
        if (count($parts) > 1) {
            return $parts[1]; // DOMAIN\userid
        }
        if (strpos($logon, '@') !== false) {
            return self::uwNetID($logon); // userid@domain
        }
        return $logon; // bare userid
    }

    /**
     * Extracts NetID from email
     * @param string $email
     * @return string
     */
    public static function uwNetID($email) // Shibboleth2 Request["eppn"] = uwnetid@washington.edu
    {
        $wUser = strtolower($email);
        $ret = CString::subStrLt($wUser, "@");
        return $ret;
    }

    /**
     * Gets users from configuration
     * @return array
     */
    public static function getUsers()
    {
        $infoa = [];
        if (static::$_cfg != null) {
            if (isset(static::$_cfg["users"])) {
                $infoa = static::$_cfg["users"];
            }
        }
        return $infoa;
    }

    /**
     * Gets user info/passwords from configuration
     * @return array
     */
    public static function getPasswords()
    {
        $infoa = [];
        if (static::$_cfg != null) {
            if (isset(static::$_cfg["uinfo"])) {
                $infoa = static::$_cfg["uinfo"];
            }
        }
        return $infoa;
    }

    /**
     * Gets groups from configuration
     * @return array
     */
    public static function getGroups()
    {
        $infoa = [];
        if (static::$_cfg != null) {
            if (isset(static::$_cfg["groups"])) {
                $infoa = static::$_cfg["groups"];
            }
        }
        return $infoa;
    }

    /**
     * Maps groups info to users
     * @return array
     */
    public static function groupsInfo2Users()
    {
        $usr = "";
        $gArray = [];
        $infoa = [];
        $wusr = self::winUser(); // Call once outside the loop for performance

        if (static::$_cfg != null) {
            if (isset(static::$_cfg["defgrpswusers"])) {
                // load default groups with users into an array
                $gArray = static::$_cfg["defgrpswusers"];
                foreach ($gArray as $grp => $value) {
                    $uInfo = CUtil::Str2a(',', $gArray[$grp]); // userlist to user array
                    foreach ($uInfo as $s) {
                        $wusr = self::winUser();
                        if ($s != "") {
                            $usr = ($s == "*") ? $wusr : $s;
                            // CMsg::_msg($usr . ":" . $grp, "u:g");
                            // CMsg::_msg($infoa[$usr], "infoa");

                            if (
                                (!isset($infoa[$usr]) || $infoa[$usr] != $grp) // add group if not exist or greater
                                && self::getGroupNo($grp) >= self::getGroupNo(isset($infoa[$usr]) ? $infoa[$usr] : null) // if usr has more than one group take the higher group
                            ) {
                                $infoa[$usr] = $grp; // add user highest group info
                                /*
                                CMsg::_msg($usr+":"+$grp, "u:g");
                                CMsg::_msg($infoa[$usr], "infoa[usr]");
                                */
                            }
                        }
                    }
                }
                // user should only has one highest group
                // CMsg::_msg($infoa, "gInfoa");
            }
        }
        return $infoa;
    }

    /**
     * Gets group for a specific user
     * @param string $usrname
     * @return string
     */
    public static function getUserGroup($usrname)
    {
        $grp = "";
        $infoa = [];
        if (static::$_cfg != null) {
            if (!isset(static::$_cfg["users"])) {
                self::setUsersInfo(); // make sure _cfg["users"] is set
            }
            if (isset(static::$_cfg["users"])) {
                $infoa = static::$_cfg["users"]; // the final users with group
                // CMsg::_msg($infoa, "getUserGroup"); // the final users with group
            } else {
                CMsg::_msg(static::$_cfg["users"] ?? null, "getUserGroup-else"); // the final users with group
            }
        }
        // need to get the highest group from this??
        foreach ($infoa as $s => $value) {
            if ($usrname != "" && $s == $usrname) {
                $grp = $infoa[$s];
                /*         
                _pln($s);
                _pln($grp);
                */
                CMsg::_msg($s . ":" . $grp, "getUserGroup-u:g");
            }
        }
        return $grp;
    }

    /**
     * Gets password for a specific user
     * @param string $usrname
     * @return mixed
     */
    public static function getUserPassword($usrname)
    {
        $infoa = [];
        if (static::$_cfg != null) {
            if (isset(static::$_cfg["uinfo"])) {
                $infoa = static::$_cfg["uinfo"];
            }
        }
        return isset($infoa[$usrname]) ? $infoa[$usrname] : null;
    }

    /**
     * Gets password for a specific user (alias)
     * @param string $usrname
     * @return mixed
     */
    public static function getPassword($usrname)
    {
        $pInfoa = self::getPasswords();
        return isset($pInfoa[$usrname]) ? $pInfoa[$usrname] : null;
    }

    /**
     * Gets info for a group
     * @param string $grpname
     * @return mixed
     */
    public static function getGroup($grpname)
    {
//        $pInfoa = self::getGroups();
        
        $pInfoa = CSetting::get("groups");
        //        return isset($pInfoa[$grpname]) ? $pInfoa[$grpname] : null;
        return ($grpname != null && isset($pInfoa[$grpname])) ? $pInfoa[$grpname] : null;
    }

    /**
     * Gets numeric value for a group
     * @param string $grpname
     * @return int
     */
    public static function getGroupNo($grpname)
    {
        return (int) (self::getGroup($grpname));
    }

    /**
     * Prints group info
     */
    public function prtGroups()
    {
//        CMsg::_dprt(self::getGroups(), "ga");
        CMsg::_dprt(CSetting::get("groups"), "ga");
    }

    /**
     * Filters a user login record down to the public fields shown in UInfo.
     *
     * @param array<string, mixed> $usrNv
     * @return array<string, mixed>
     */
    public static function filterUInfoFields(array $usrNv): array
    {
        $allowed = ['appid', 'usrname', 'usrgroup', 'usrgrpno', 'usrentity'];
        $filtered = [];
        foreach ($allowed as $field) {
            if (isset($usrNv[$field]) && CString::IsEmpty((string) $usrNv[$field]) === false) {
                $filtered[$field] = $usrNv[$field];
            }
        }
        return $filtered;
    }

    /**
     * Sets user information list
     * @param array $UsrNv
     */
    public static function setUsrsInfo($UsrNv)
    {
        if (isset(static::$_usrs) && count(static::$_usrs) > 40) {
            static::$_usrs = []; // reset
        }
        $UsrInfo = [];
        if ($UsrNv != null && count($UsrNv) > 0) {
            // Iterate through the collection.
            foreach (array_keys($UsrNv) as $s) {
                if (CString::IsEmpty($s) == false && CString::IsEmpty($UsrNv[$s]) == false) {
                    $UsrInfo[$s] = $UsrNv[$s]; // add each appid, usrname, usrgroup, usrgrpno, usrentity
                }
            }
            static::$_usrs[] = $UsrInfo; // set static _usrs
        }
    }

    /**
     * Appends an authenticated login entry to the session user-info list so
     * UInfo retains logins across PHP requests.
     *
     * @param array<string, mixed> $usrNv
     */
    public static function recordSessionUsrsInfo(array $usrNv): void
    {
        $entry = self::filterUInfoFields($usrNv);
        if ($entry === []) {
            return;
        }

        $session = CCore::getSessionStore();
        $rows = $session->get('usrs', []);
        if (!is_array($rows) || count($rows) > 40) {
            $rows = [];
        }
        $rows[] = $entry;
        $session->set('usrs', $rows);
        static::$_usrs = $rows;
    }

    /**
     * Returns accumulated login entries for the UInfo view.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function getUsrsInfo(): array
    {
        if (is_array(static::$_usrs) && static::$_usrs !== []) {
            return static::$_usrs;
        }

        $session = CCore::getSessionStore();
        $rows = $session->get('usrs', []);
        if (is_array($rows) && $rows !== []) {
            return $rows;
        }

        $current = $session->get('uinfo', []);
        if (is_array($current) && $current !== []) {
            $entry = self::filterUInfoFields($current);
            if ($entry !== []) {
                return [$entry];
            }
        }

        return [];
    }

    /**
     * Sets current login info for user
     * @param string $app
     * @param string $usrname
     * @param string $usrentity
     */
    public static function setUserLoginInfo($app, $usrname, $usrentity = "")
    {
        CMsg::_dmsg($usrname, "setUserLoginInfo-usrname");
        $UsrNv = [];
        if (CString::IsEmpty($usrname) == false) {
            $UsrNv = self::getUserInfo($usrname);
            $UsrNv["appid"] = $app;
            $UsrNv["usrentity"] = $usrentity;
            CMsg::_dmsg($UsrNv, "setUserLoginInfo");
            if (isset($UsrNv["usrname"]) && CString::IsEmpty((string) $UsrNv["usrname"]) == false) {
                static::$_usr = $UsrNv; // set static _usr
                self::setUsrsInfo($UsrNv); // for showing in UInfo view
                $session = CCore::getSessionStore();
                $session->set("usrname", $UsrNv["usrname"]);
                $session->set("usrgroup", $UsrNv["usrgroup"]);
                $session->set("usrentity", $UsrNv["usrentity"]);
                $session->set("uinfo", $UsrNv);
                CMsg::_dmsg($UsrNv, "setUserLoginInfo-usr");
            }
        } else {
            CMsg::_dmsg($usrname, "setUserLoginInfo-else");
        }
    }

    /**
     * Formats user info text for display
     * @return string
     */
    public static function setUsrInfoText()
    {
        $usrInfoText = "";
        static::$_usr = CUtil::getSessNv("uinfo"); // use session instead
        CMsg::_dmsg(static::$_usr, "setUsrInfoText");
        if (
            is_array(static::$_usr)
            && !empty(static::$_usr["usrname"])
            && !empty(static::$_usr["usrgroup"])
            && !empty(static::$_usr["usrgrpno"])
        ) // return if null
        {
            /*
            $usrname = static::$_usr["usrname"];
            $usrgrp = static::$_usr["usrgroup"];
            $usrgrpno = static::$_usr["usrgrpno"];
            if ($usrname != "" && $usrgrp != "" && $usrgrpno != "")
            {
            */
            $usrentity = isset(static::$_usr["usrentity"]) ? static::$_usr["usrentity"] : "";
            $sentity = ($usrentity != "") ? ":" . $usrentity : "";
            $loggedIn = "[" . static::$_usr["usrname"] . $sentity . "]";
            $usrInfoText = $loggedIn . " (" . static::$_usr["usrgroup"] . ":" . static::$_usr["usrgrpno"] . ")"; // setUsrInfoText
            static::$_usr["loggedin"] = $usrInfoText; // IMPORTANT need this for the login to work

            // $_SESSION["entity"] = $usrentity;
            $session = CCore::getSessionStore();
            $session->set("loggedin", $loggedIn);
            $session->set("uinfotxt", $usrInfoText);
            // }
        }
        return $usrInfoText;
    }

    /**
     * Gets user information bundle
     * @param string $usrname
     * @return array
     */
    public static function getUserInfo($usrname)
    {
        $UsrInfo = [];
        $UsrInfo["usrname"] = $usrname;
        $UsrInfo["usrgroup"] = self::getUserGroup($usrname);
        $UsrInfo["usrgrpno"] = self::getGroup($UsrInfo["usrgroup"]);
        $UsrInfo["usrpw"] = self::getUserPassword($usrname);
        CMsg::_dmsg($UsrInfo, "getUserInfo");

        return $UsrInfo;
    }

    /**
     * Converts login info to list item HTML
     * @return string
     */
    public static function loginInfo2Li($loginUrl)
    {
        $loggedIn = "";
        $Link = array_fill(0, 2, null);
        if (self::IntgOrWeb() === true) {
            static::$_usr = CUtil::getSessNv("uinfo"); // use session instead
//            CMsg::_msg(static::$_usr, "loginInfo2Li");

            if (static::$_usr != null && !CString::IsEmpty(isset(static::$_usr["loggedin"]) ? static::$_usr["loggedin"] : null)) { // need to change this to session
                $loggedIn = static::$_usr["loggedin"];
            }
            if (CString::IsEmpty($loggedIn) == false) {
                $Link[0] = "Logout";
                $Link[1] = CUtil::tap(CSetting::get(("urllogout")));
            } else {
                $Link[0] = "Login";
                //                $Link[1] = CUtil::tap(CSetting::get(("urllogin"));
                $Link[1] = CUtil::tap($loginUrl);
            }
        }
        //        CMsg::_msg($loggedIn, "loginInfo2Li");
        return "</a></li><li><a href=\"" . $Link[1] . "\">" . $Link[0] . "</a></li>";
    }

    /**
     * Checks login type
     * @return bool
     */
    public static function IntgOrWeb()
    {
        $ret = false;
        if (self::isIntrgUser() == true || CSetting::get("logintype") == "web") {
            $ret = true;
        }
        return $ret;
    }

    /**
     * Validates if user has access to task
     * @param string $task
     * @param string $usrname
     * @return bool
     */
    public static function IsTaskUsrOk($task, $usrname)
    {
        $allowAccess = false;
        if (CString::IsEmpty($task) == false && CString::IsEmpty($usrname) == false) {
            $tgrp = CUtil::TaskGroup($task);
            static::$_usr = CUtil::getSessNv("uinfo"); // use session instead
            if (self::IsUsrGrpComp(static::$_usr["usrgroup"] ?? null, $tgrp, ">=") == true) {
                // CMsg::_msg($tgrp, "IsTaskUsrOk");
                $allowAccess = true;
            }
        }
        return $allowAccess;
    }

    /**
     * Validates menu access
     * @param array $mnua
     * @param string $mnuType
     * @return bool
     */
    public static function isUsrHasAccess2Mnu($mnua, $mnuType)
    {
        $allowAccess = false;
        if (!isset($mnua) || $mnua==null ) return $allowAccess; // guard for bad value

        $usrname = "";
        static::$_usr = CUtil::getSessNv("uinfo"); // use session instead

        if (static::$_usr != null && !CString::IsEmpty(isset(static::$_usr["usrname"]) ? static::$_usr["usrname"] : null)) {
            $usrname = static::$_usr["usrname"];
        }

        $sCtl = "";
        $qsa = CUtil::qs2nv();
        if ($qsa != null && count($qsa) > 0) {
            $keys = array_keys($qsa);
            $sCtl = strtolower((string) $qsa[$keys[0]]);
        }
        $mnuUrl = CUtil::qs2nv($mnua[0]); // get the url from menu array
        $mnuKeys = array_keys($mnuUrl);
        $task = strtolower((string) $mnuUrl[$mnuKeys[0]]);
        if (
            self::IsTaskUsrOk($task, $usrname) == true
            && ($mnuType == $sCtl || $mnuType == CCore::getSelectedViewSet()) // only show menu items and submenu items of the current view
        ) {
            // CMsg::_msg($task, "mtask");
            // CMsg::_msg($usrname, "usrname");

            $allowAccess = true;
        }
        return $allowAccess;
    }

    /**
     * Checks if menu has public access
     * @param array $mnua
     * @param string $mnuType
     * @return bool
     */
    public static function isPublicAccess4Mnu($mnua, $mnuType)
    {
        $allowAccess = false;
        if (!isset($mnua) || $mnua==null ) return $allowAccess; // guard for bad value
        $sCtl = "";
        $qsa = CUtil::qs2nv();
        if ($qsa != null && count($qsa) > 0) {
            $keys = array_keys($qsa);
            $sCtl = strtolower((string) $qsa[$keys[0]]);
        }
        $mnuNameReqGrp = CUtil::TaskGroup($sCtl);
        $mnuGrp = CUtil::TaskGroup($mnuType);
        $mnuUrl = CUtil::qs2nv($mnua[0]); // get the url from menu array
        $mnuUrlKeys = array_keys($mnuUrl);
        $mUrlGrp = CUtil::TaskGroup($mnuUrl[$mnuUrlKeys[0]]);
        $selview = CCore::getSelectedViewSet();
        if (
            CString::IsEmpty($mnuGrp) // when url at home no controller
            // && CString::IsEmpty($mnuNameReqGrp) // mnu not require login or public, comment out since it might not be empty on the sCtrl
            && CString::IsEmpty($mUrlGrp)
            && ($mnuType == $sCtl || $mnuType == $selview) // DON'T TOUCH, only show menu items and submenu items of the current view
        ) {
            $allowAccess = true;
        }
        /*
        else
        {
          CMsg::_msg($mnuNameReqGrp, "mnuNameReqGrp");
          CMsg::_msg($mUrlGrp, "mUrlGrp-else");
          CMsg::_msg($mnuUrl, "mnuUrl-lnka");
          CMsg::_msg($mnuGrp, "mnuGrp");
          CMsg::_msg($sCtl, "sCtl");
          CMsg::_msg($selview, "selview");
          CMsg::_msg($mnuType, "mnuType");
        }
        */
        return $allowAccess;
    }

    /**
     * Computes MD5 hash
     * @param string $input
     * @return string
     */
/** Plain MD5 as lowercase hex (same as md5($input)). front/learn compare against it
 *  directly; users and eJV pass in their own input (Users::verifyPassword, CJv::md5hash). */  
    public static function GetMd5Hash($input)
    {
        // MD5 md5Hash = MD5.Create();
        // Convert the input string to a byte array and compute the hash.
        $data = unpack('C*', md5($input, true));

        // Create a new Stringbuilder to collect the bytes
        // and create a string.
        $sBuilder = "";

        // Loop through each byte of the hashed data 
        // and format each one as a hexadecimal string.
        foreach ($data as $byte) {
            $sBuilder .= sprintf("%02x", $byte);
        }

        // Return the hexadecimal string.
        return $sBuilder;
    }

    // string source = "Hello World!";
    // Verify a hash against a string.
    // VerifyMd5Hash(md5Hash, source, hash))
    /**
     * Verifies MD5 hash
     * @param string $input
     * @param string $hash
     * @return bool
     */
    public static function VerifyMd5Hash($input, $hash)
    {
        // Hash the input.
        $hashOfInput = self::GetMd5Hash($input);

        // Create a StringComparer and compare the hashes.
        if (strcasecmp($hashOfInput, $hash) == 0) {
            return true;
        } else {
            return false;
        }
    }

    /**
     * Initializes user info from configuration
     */
    public static function setUsersInfo()
    {
        if (!isset(static::$_cfg))
            return;
        // set users and uinfo from default
        // static::$_cfg["users"] = static::$_cfg["defusers"];
//        pln(static::$_cfg,'setUsersInfo');
//        pln(CCore::$_cfg,'setUsersInfo');
        static::$_cfg["uinfo"] = static::$_cfg["defuinfo"];

        $gInfoa = [];
        $infoa = [];

        // infoa = static::$_cfg["users"];
        // CMsg::_msg($infoa, "infoa-b");
        $gInfoa = self::groupsInfo2Users(); // load group info into _cfg users array

        // CMsg::_msg($gInfoa, "gInfoa");

        if ($gInfoa != null) {
            $infoa = array_merge($infoa, $gInfoa);
        }
        static::$_cfg["users"] = $infoa;
        CCore::IsLoginedUser(); // restore from cookie?, need to think more about this

        // CMsg::_msg($infoa, "setUsersInfo");
    }

    /**
     * Placeholder check for approver logic
     * @param string $usrname
     * @return bool
     */
    public static function DUP_NOT_USE_IsApprover($usrname)
    {
        $allowAccess = false;

        // CMsg::_msg($usrname, "usrname");
        if (CString::IsEmpty($usrname) == false) {
            static::$_usr = CUtil::getSessNv("uinfo"); // use session instead

            $iusrgrpno = self::getGroupNo(isset(static::$_usr["usrgroup"]) ? static::$_usr["usrgroup"] : null);
            // int iusrgrpno = (int) static::$_usr["usrgrpno"];
            $imnureqgrpno = self::getGroupNo("user");
            /*
            CMsg::_msg($iusrgrpno, "iusrgrpno");
            CMsg::_msg($imnureqgrpno, "imnureqgrpno");
            */
            // is usr login, usrgrp above "user" group number
            if ($iusrgrpno > 0 && $iusrgrpno >= $imnureqgrpno) {
                $allowAccess = true;
            }
        }
        return $allowAccess;
    }

    /**
     * Compares user group levels
     * @param string $usrgrp
     * @param string $grp
     * @param string $opr
     * @return bool
     */
    public static function IsUsrGrpComp($usrgrp, $grp, $opr = ">=")
    {
        $allowAccess = false;
        if ((CString::IsEmpty($usrgrp) == false) && CString::IsEmpty($grp) == false) {
            $iusrgrpno = self::getGroupNo($usrgrp);
            $imnureqgrpno = self::getGroupNo($grp);
            
//            pln($iusrgrpno, "iusrgrpno");
//            pln($imnureqgrpno, "imnureqgrpno");
            
            // is usr login, usrgrp above "user" group number
//            if ($iusrgrpno > 0) {
                switch ($opr) {
                    case ">=":
                        if ($iusrgrpno >= $imnureqgrpno) {
//            pln($opr, "opr");                            
                            $allowAccess = true;
                        }
                        break;
                    case "<=":
                        if ($iusrgrpno <= $imnureqgrpno) {
                            // CMsg::_msg($opr, "opr");
                            $allowAccess = true;
                        }
                        break;
                    case "==":
                        if ($iusrgrpno == $imnureqgrpno) {
                            // CMsg::_msg($opr, "opr");
                            $allowAccess = true;
                        }
                        break;
                    case ">":
                        if ($iusrgrpno > $imnureqgrpno) {
                            // CMsg::_msg($opr, "opr");
                            $allowAccess = true;
                        }
                        break;
                    default:
                        break;
                }
//            }
        }
        return $allowAccess;
    }

    /**
     * Validates user level based on session
     * @param string $grp
     * @param string $opr
     * @return bool
     */
    public static function IsUsrLevel($grp, $opr = ">=")
    {
        static::$_usr = CUtil::getSessNv("uinfo"); // use session instead

        return self::IsUsrGrpComp(isset(static::$_usr["usrgroup"]) ? static::$_usr["usrgroup"] : null, $grp, $opr);
    }
public static function isAboveGrp(string $group): bool
{
    $uinfo = CCore::getSessionStore()->get('uinfo', []);
    $uinfo = is_array($uinfo) ? $uinfo : [];
    $have = CSecs::getGroupNo($uinfo['usrgroup'] ?? 'guest');
    return $have > CSecs::getGroupNo($group);
}    
}
