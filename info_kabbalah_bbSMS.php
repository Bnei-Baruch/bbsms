<?php
/*
 +--------------------------------------------------------------------+
 | CiviCRM version 4.5                                                |
 +--------------------------------------------------------------------+
 | Copyright CiviCRM LLC (c) 2004-2014                                |
 +--------------------------------------------------------------------+
 | This file is a part of CiviCRM.                                    |
 |                                                                    |
 | CiviCRM is free software; you can copy, modify, and distribute it  |
 | under the terms of the GNU Affero General Public License           |
 | Version 3, 19 November 2007 and the CiviCRM Licensing Exception.   |
 |                                                                    |
 | CiviCRM is distributed in the hope that it will be useful, but     |
 | WITHOUT ANY WARRANTY; without even the implied warranty of         |
 | MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.               |
 | See the GNU Affero General Public License for more details.        |
 |                                                                    |
 | You should have received a copy of the GNU Affero General Public   |
 | License and the CiviCRM Licensing Exception along                  |
 | with this program; if not, contact CiviCRM LLC                     |
 | at info[AT]civicrm[DOT]org. If you have questions about the        |
 | GNU Affero General Public License or the licensing of CiviCRM,     |
 | see the CiviCRM license FAQ at http://civicrm.org/licensing        |
 +--------------------------------------------------------------------+
*/

/*
 var url = "http://api.inforu.co.il/inforufrontend/WebInterface/SendMessageByNumber.aspx?"
  url += "UserName=" + userName;
  url += "&Password=" + password;
  url += "&SenderCellNumber=" + sender;
  url += "&MessageString=" + message;
  url += "&CellNumber=";
  for (var i=0; i<phonesArray.length; i++)
  {
    url += phonesArray[i] + ";"
  }

  return url;
 */

/**
 *
 * @package CRM
 * @copyright CiviCRM LLC (c) 2004-2014
 * $Id$
 *
 */
class info_kabbalah_bbSMS extends CRM_SMS_Provider
{

    /**
     * api type to use to send a message
     * @var    string
     */
    protected $_apiType = 'http';

    /**
     * provider details
     * @var    string
     */
    protected $_providerInfo = array();

    /**
     * Clickatell API Server Session ID
     *
     * @var string
     */
    protected $_sessionID = NULL;

    protected $_messageType = array(
        'SMS_TEXT',
    );

    protected $_messageStatus = array(
        '1' => 'OK',
        '-1' => 'Failed',
        '-2' => 'Bad user name or password',
        '-6' => 'Recipients Data Not Exists',
        '-9' => 'Message Text Not Exists',
        '-11' => 'Illegal XML',
        '-13' => 'User Quota Exceeded',
        '-14' => 'Project Quota Exceeded',
        '-15' => 'Customer Quota Exceeded',
        '-16' => 'Wrong Date/Time',
        '-17' => 'Wrong Number Parameter',
        '-18' => 'No Valid Recepients',
        '-20' => 'Invalid Sender Number',
        '-21' => 'Invalid Sender Name',
        '-22' => 'User Blocked',
        '-26' => 'User Authentication Error',
        '-28' => 'Network Type Not Supported',
        '-29' => 'Not All Network Types Supported',
        '-30' => 'Invalid Sender Identification',
    );

    /**
     * We only need one instance of this object. So we use the singleton
     * pattern and cache the instance in this variable
     *
     * @var object
     * @static
     */
    static private $_singleton = array();

    /**
     * Constructor
     *
     * Create and auth a Clickatell session.
     *
     * @param array $provider
     * @param bool $skipAuth
     *
     * @return \info_kabbalah_bbSMS
     */
    function __construct($provider = array(), $skipAuth = FALSE)
    {
        // initialize vars
        $this->_apiType = $provider['api_type'] ?? 'http';
        $this->_providerInfo = $provider;
    }

    /**
     * singleton function used to manage this object
     *
     * @param array $providerParams
     * @param bool $force
     * @return object
     * @static
     */
    static function &singleton($providerParams = array(), $force = FALSE)
    {
        $providerID = $providerParams['provider_id'] ?? NULL;
        $skipAuth = $providerID ? FALSE : TRUE;
        $cacheKey = (int)$providerID;

        if (!isset(self::$_singleton[$cacheKey]) || $force) {
            $provider = array();
            if ($providerID) {
                $provider = CRM_SMS_BAO_Provider::getProviderInfo($providerID);
            }
            self::$_singleton[$cacheKey] = new info_kabbalah_bbSMS($provider, $skipAuth);
        }
        return self::$_singleton[$cacheKey];
    }

    /**
     * Send an SMS message via the Inforu gateway
     *
     * @param string $recipients
     * @param array $header
     * @param string $message
     * @param int|null $jobID
     * @param int|null $userID
     *
     * @return bool
     * @throws CRM_Core_Exception
     *   When the gateway did not accept the message. CiviCRM ignores the return
     *   value and counts the message as sent unless an exception is thrown.
     */
    function send($recipients, $header, $message, $jobID = NULL, $userID = NULL)
    {
        $message_text = preg_replace("/\r|\n/", "", $message); // remove line breaks
        $xml = '<Inforu>' . PHP_EOL;
        $xml .= '  <User>' . PHP_EOL;
        $xml .= '    <Username>' . $this->escape($this->_providerInfo['username'] ?? '') . '</Username>' . PHP_EOL;
        $xml .= '    <Password>' . $this->escape($this->_providerInfo['password'] ?? '') . '</Password>' . PHP_EOL;
        $xml .= '  </User>' . PHP_EOL;
        $xml .= '  <Content Type="sms">' . PHP_EOL;
        //TODO: max of 460 characters, is probably not multi-lingual
        $xml .= '    <Message>' . $this->escape($message_text) . '</Message>' . PHP_EOL;
        $xml .= '  </Content>' . PHP_EOL;
        $xml .= '  <Recipients Type="sms">' . PHP_EOL;
        $xml .= '    <PhoneNumber>' . $this->escape($recipients) . '</PhoneNumber>' . PHP_EOL;
        $xml .= '  </Recipients>' . PHP_EOL;
        $xml .= '  <Settings Type="sms">' . PHP_EOL;
        $xml .= '    <Sender>' . $this->escape($this->_providerInfo['api_params']['sender'] ?? '') . '</Sender>' . PHP_EOL;
        $xml .= '  </Settings>' . PHP_EOL;
        $xml .= '</Inforu>' . PHP_EOL;

        try {
            $this->checkResponse($this->post($xml));
        } catch (CRM_Core_Exception $e) {
            CRM_Core_Error::debug_log_message("bbSMS: not sent to $recipients: " . $e->getMessage());
            throw $e;
        }

        $this->createActivity(0, $message, $header, $jobID, $userID);
        return TRUE;
    }

    /**
     * Escape a value for use in the request XML
     */
    protected function escape($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * POST the request XML to the gateway
     *
     * @param string $xml
     *
     * @return string HTTP response body
     * @throws CRM_Core_Exception
     */
    protected function post($xml)
    {
        // Providers are configured as http://.../SendMessageXml.ashx?InforuXML=
        // The gateway no longer answers on http, and the XML goes in the body,
        // which keeps the password out of URLs and access logs.
        $url = strtok((string) ($this->_providerInfo['api_url'] ?? ''), '?');
        $url = preg_replace('#^http://#i', 'https://', (string) $url);

        $ch = curl_init();
        curl_setopt_array($ch, array(
            CURLOPT_URL => $url,
            CURLOPT_POST => TRUE,
            CURLOPT_POSTFIELDS => http_build_query(array('InforuXML' => $xml)),
            CURLOPT_RETURNTRANSFER => TRUE,
            CURLOPT_FAILONERROR => TRUE,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_USERAGENT => 'CiviCRM - http://civicrm.org/',
        ));
        $response = curl_exec($ch);
        if ($response === FALSE) {
            throw new CRM_Core_Exception('SMS gateway error: ' . curl_error($ch) . ' (code ' . curl_errno($ch) . ')');
        }
        return $response;
    }

    /**
     * Make sure the gateway accepted the message
     *
     * @param string $response
     *   <Result><Status>1</Status><Description>...</Description>...</Result>
     *
     * @throws CRM_Core_Exception
     */
    protected function checkResponse($response)
    {
        $result = simplexml_load_string($response, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        if ($result === FALSE || !isset($result->Status)) {
            throw new CRM_Core_Exception('SMS gateway returned an unexpected response');
        }
        $status = trim((string) $result->Status);
        if ($status !== '1') {
            $reason = $this->_messageStatus[$status] ?? trim((string) $result->Description);
            throw new CRM_Core_Exception("SMS gateway refused the message: $reason (status $status)");
        }
    }

    /**
     * Authenticate
     *
     * @return mixed true on sucess or PEAR_Error object
     * @access public
     * @since 1.1
     */
    function authenticate()
    {
        return TRUE;
    }

    /**
     * @param $url
     * @param $postDataArray
     * @param null $id
     *
     * @return object|string
     */
    function formURLPostData($url, &$postDataArray, $id = NULL) {
        $url = $this->_providerInfo['api_url'] . $url;
        // GK 13102017 - New API doesn't need this param
        // $postDataArray['session_id'] = $this->_sessionID;
        if ($id) {
            if (strlen($id) < 32 || strlen($id) > 32) {
                return PEAR::raiseError('Invalid API Message Id');
            }
            $postDataArray['apimsgid'] = $id;
        }
        return $url;
    }
}
