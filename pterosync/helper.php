<?php


use Illuminate\Database\Capsule\Manager as Capsule;

class PteroSyncInstance
{
    private static PteroSyncInstance|null $instance = null;
    public $swap_as_gb = false;
    public $disk_as_gb = false;
    public $memory_as_gb = false;
    public $show_server_information = false;
    public $show_resource_usage = true;
    public $api_timeout = 20;
    public $enable_client_area_password_changer = true;
    public $enable_client_self_link = true;
    // 新面板帳號的介面語言，例如 zh；留空則使用面板的預設值。
    public $panel_language = '';
    public $enable_whmcs_user_sync = false;

    public $allow_startup_edit = false;
    public $allow_variables_edit = false;

    public $game_panel = "pterodactyl";

   // public $server_port_offset = 0;

    public $dynamic_variables = [];

    public $dynamic_environment_array = [];

    public $jsPath = '';
    public $cssPath = '';

    public array $panelCurlConfig = [
        'user' => 'PteroSync',
        'accept' => 'Application/vnd.pterodactyl.v1+json'
    ];

    public array $curlRequestSettings = [
        'pterodactyl' => [
            'user' => 'PteroSync',
            'accept' => 'Application/vnd.pterodactyl.v1+json'
        ],
        'wisp' => [
            'user' => 'WISP',
            'accept' => 'Application/vnd.wisp.v1+json',
        ]
    ];

    public $fetchingPagination = [];
    /**
     * @var true
     */
    public bool $fetching = true;
    public int $fetchingNextPage = 1;
    public array $fetchedResults = [];
    public array $hooksData = [];
    public bool $use_alias_ip = false;
    public $service_id = 0;
    /**
     * @var false|mixed
     */
    public $dedicated_ip = false;
    public string $server_ip = "0";
    public int $server_port = 0;
    public string|bool $server_alias_ip = false;
    /**
     * @var array|mixed
     */
    public array $node = [];
    public array $node_allocations = [];
    public array $variables = [];
    private array|false $server = false;

    public function __construct()
    {

        global $CONFIG;
        $data = file_get_contents(dirname(__FILE__) . '/config.json');
        $data = json_decode($data, true);
        if (!$data) {
            throw new Exception('PteroSync 的 config.json 不是有效的 JSON 格式。');
        }
        foreach ($data as $key => $value) {
            $this->$key = $value;
        }
        if (isset($this->curlRequestSettings[$this->game_panel])) {
            $this->panelCurlConfig = $this->curlRequestSettings[$this->game_panel];
        }

        $whmcsBaseUrl = rtrim($CONFIG['SystemURL'], '/');
        $this->jsPath = $whmcsBaseUrl . '/modules/servers/pterosync/pterosync.js?v=' . time();
        $this->cssPath = $whmcsBaseUrl . '/modules/servers/pterosync/pterosync.css?v=' . time();
    }


    public static function get(): ?PteroSyncInstance
    {
        if (self::$instance === null) {
            self::$instance = new PteroSyncInstance();
        }
        return self::$instance;
    }

    public function getServer()
    {
        if (!$this->server) {
            $server = Capsule::table('tblservers')
                ->where('type', 'pterosync')
                ->first();
            $this->server = [
                'serverhostname' => $server->hostname,
                'serverusername' => $server->username,
                'serverpassword' => decrypt($server->password),
                'serveraccesshash' => $server->accesshash,
                'serversecure' => $server->secure,
                'serverport' => $server->port,
            ];
        }
        return $this->server;
    }

    public function getClient($userId)
    {
        if (isset($_SESSION['uid'])) return $this->getClientById($_SESSION['uid']);
        $client = Capsule::table('tblusers_clients')
            ->where('auth_user_id', '=', $userId)
            ->orderBy('last_login', 'desc')
            ->first();
        if ($client) return $this->getClientById($client->client_id);
        logModuleCall("PteroSync-WHMCS", '找不到這個使用者對應的客戶', ['userId' => $userId], '', '');
        return false;
    }

    private function getClientById($id)
    {
        try {
            return WHMCS\User\Client::findOrFail($id);
        } catch (Exception $e) {
            logModuleCall("PteroSync-WHMCS", '找不到這個客戶編號的資料', ['clientId' => $id], '', '');
            return false;
        }

    }

    public function changePterodactylPassword($userResult, $params, $password)
    {
        $updateResult = pteroSyncApplicationApi($params, 'users/' . $userResult['attributes']['id'], [
            'username' => $userResult['attributes']['username'],
            'email' => $userResult['attributes']['email'],
            'first_name' => $userResult['attributes']['first_name'],
            'last_name' => $userResult['attributes']['last_name'],
            'password' => $password
        ], 'PATCH');
        if ($updateResult['status_code'] !== 200) throw new Exception('無法修改密碼，錯誤代碼：' . $updateResult['status_code']);
    }

    public function updatePterodactylUserData($userResult, $params, $column): void
    {
        $defaultAttributes = [
            'username' => $userResult['attributes']['username'],
            'email' => $userResult['attributes']['email'],
            'first_name' => $userResult['attributes']['first_name'],
            'last_name' => $userResult['attributes']['last_name'],
        ];
        $arr = array_merge($defaultAttributes, $column);

        $updateResult = pteroSyncApplicationApi($params, 'users/' . $userResult['attributes']['id'], $arr, 'PATCH');

        if ($updateResult['status_code'] !== 200) {
            $message = '無法更新面板帳號 ' . json_encode($column) . '，錯誤代碼：' . $updateResult['status_code'];
            if (isset($updateResult['errors']) && is_array($updateResult['errors'])) {
                $message = '無法更新面板帳號：';
                foreach ($updateResult['errors'] as $error) {
                    $message .= $error['detail'] . '<br>';
                }
            }
            throw new Exception($message);
        }

    }

    public function getPterodactylUser($params, array $client = [], $create = true)
    {
        $userResult = pteroSyncApplicationApi($params, 'users/external/' . $client['id']);
        if ($userResult['status_code'] === 404) {
            if (!isset($client['email'])) return $userResult;

            if (PteroSyncInstance::get()->game_panel == 'wisp') {
                $userResult = pteroSyncApplicationApi($params, 'users?search=' . urlencode($client['email']));
            } elseif (PteroSyncInstance::get()->game_panel == 'pterodactyl') {
                $userResult = pteroSyncApplicationApi($params, 'users?filter[email]=' . urlencode($client['email']));
            }

            // 面板已有相同 Email 的帳號時，新伺服器照常放進該帳號，但不在這裡綁定（external_id）。
            // Email 相同不代表是本人，而綁定後就能重設面板密碼，因此要由客戶驗證 Email，或由管理員在後台按「綁定面板帳號」。
            if ($userResult['status_code'] !== 200) return $userResult;
            foreach ($userResult['data'] as $value) {
                if (strtolower($value['attributes']['email']) === strtolower($client['email'])) {
                    $value['status_code'] = 200;
                    return $value;
                }
            }
            $userResult = $this->createPteroUser($client, $params);
        }
        return $userResult;
    }


    public function addFileLog($data, $title = 'Log')
    {
        $logDir = __DIR__ . '/log';
        $file = sprintf('%s/.%s-%s.log', $logDir, $this->service_id, date('Y-m-d'));

        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
            chown($logDir, fileowner(__FILE__));
            chgrp($logDir, filegroup(__FILE__));
        }
        $content = PHP_EOL;
        $content .= PHP_EOL;
        $content .= '開始：' . $title . PHP_EOL;
        $content .= '時間：' . date('Y-m-d H:i:s');
        $content .= PHP_EOL;
        $content .= print_r($data, true);
        $content .= PHP_EOL;
        $content .= '結束：' . $title;
        file_put_contents($file, $content, FILE_APPEND);
    }

    public function getDynamicEnvironmentArray(): array
    {
        return $this->dynamic_environment_array;
    }

    /**
     * @param array $client
     * @param array $arr
     * @param $params
     * @return mixed
     */
    private function createPteroUser(array $client, $params): mixed
    {
        $arr = [
            'username' => $client['username'],
            'email' => $client['email'],
            'first_name' => $client['firstname'],
            'last_name' => $client['lastname'],
            'external_id' => (string)$client['id'],
        ];
        if (isset($client['password'])) {
            $arr['password'] = $client['password'];
        }
        if ($this->panel_language !== '') {
            $arr['language'] = $this->panel_language;
        }
        return pteroSyncApplicationApi($params, 'users', $arr, 'POST');
    }
}

function pteroSyncLog(string $action, string $string, array $array)
{
    logModuleCall("PteroSync-WHMCS", $action, $string, $array);
}

function pteroSyncGetHostname(array $params)
{

    $hostname = $params['serverhostname'];

    if ($hostname === '') throw new Exception('找不到面板網址，請確認商品已設定伺服器群組。');
    // For whatever reason, WHMCS converts some characters of the hostname to their literal meanings (- => dash, etc) in some cases
    foreach ([
                 'DOT' => '.',
                 'DASH' => '-',
             ] as $from => $to) {
        $hostname = str_replace($from, $to, $hostname);
    }
    if (ip2long($hostname) !== false) $hostname = 'http://' . $hostname;
    else $hostname = ($params['serversecure'] ? 'https://' : 'http://') . $hostname;
    return rtrim($hostname, '/');
}

function pteroSyncApiHandler(mixed $method, array $data, CurlHandle|false $curl, array $headers, mixed $dontLog, string $url): mixed
{
    if ($method === 'POST' || $method === 'PATCH') {
        $jsonData = json_encode($data);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $jsonData);
        $headers[] = "Content-Type: application/json";
        $headers[] = "Content-Length: " . strlen($jsonData);
    }

    curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

    $response = curl_exec($curl);
    $responseData = json_decode($response, true);
    $responseData['status_code'] = curl_getinfo($curl, CURLINFO_HTTP_CODE);

    if ($responseData['status_code'] === 0 && !$dontLog) logModuleCall("PteroSync-WHMCS", "連線錯誤", curl_error($curl), "");

    curl_close($curl);
    if (isset($data['password'])) {
        //let's unset that ?
        unset($data['password']);
    }
    if (!$dontLog) logModuleCall("PteroSync-WHMCS", $method . " - " . $url,
        isset($data) ? json_encode($data) : "",
        print_r($responseData, true));

    return $responseData;
}

/**
 * @param string $url
 * @param mixed $method
 * @return CurlHandle|false
 */
function getCurl_init(string $url, mixed $method): false|CurlHandle
{
    $curl = curl_init();
    curl_setopt($curl, CURLOPT_URL, $url);
    curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
    curl_setopt($curl, CURLOPT_CUSTOMREQUEST, $method);
    curl_setopt($curl, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2);
    curl_setopt($curl, CURLOPT_USERAGENT, PteroSyncInstance::get()->panelCurlConfig['user'] . "-WHMCS");
    curl_setopt($curl, CURLOPT_FOLLOWLOCATION, 1);
    curl_setopt($curl, CURLOPT_POSTREDIR, CURL_REDIR_POST_301);
    curl_setopt($curl, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($curl, CURLOPT_TIMEOUT, max(5, (int)PteroSyncInstance::get()->api_timeout));
    return $curl;
}

function pteroSyncApplicationApi(array $params, $endpoint, array $data = [], $method = "GET", $dontLog = false)
{
    $url = pteroSyncGetHostname($params) . '/api/application/' . $endpoint;

    $curl = getCurl_init($url, $method);

    $headers = [
        "Authorization: Bearer " . $params['serverpassword'],
        "Accept: " . PteroSyncInstance::get()->panelCurlConfig['accept'],
    ];

    return pteroSyncApiHandler($method, $data, $curl, $headers, $dontLog, $url);
}


function pteroSyncClientApi(array $params, $endPoint, array $data = [], $method = "GET", $dontLog = false)
{
    $url = pteroSyncGetHostname($params) . '/api/client/' . $endPoint;
    $curl = getCurl_init($url, $method);

    $headers = [
        "Authorization: Bearer " . $params['serveraccesshash'],
        "Accept: " . PteroSyncInstance::get()->panelCurlConfig['accept'],
    ];

    return pteroSyncApiHandler($method, $data, $curl, $headers, $dontLog, $url);
}

function pteroSyncGetMemorySwapAndDisk($params)
{

    $memory = pteroSyncGetOption($params, 'memory');
    if (!is_numeric($memory) && ($memory != '0' && $memory != '')) {
        throw new Exception('記憶體的數值無效，請輸入整數，例如 1、2、3。也請檢查商品的可設定選項。');
    }
    if (PteroSyncInstance::get()->memory_as_gb) {
        $memory = pteroSyncConvertToMB($memory);
    }

    $swap = (int)pteroSyncGetOption($params, 'swap');
    if (!is_numeric($swap) && ($swap != '0' && $swap != '')) {
        throw new Exception('Swap 的數值無效，請輸入整數，例如 1、2、3。也請檢查商品的可設定選項。');
    }

    if (PteroSyncInstance::get()->swap_as_gb) {
        $swap = pteroSyncConvertToMB($swap);
    }

    $disk = (int)pteroSyncGetOption($params, 'disk');
    if (!is_numeric($disk) && ($disk != '0' && $disk != '')) {
        throw new Exception('磁碟空間的數值無效，請輸入整數，例如 1、2、3。也請檢查商品的可設定選項。');
    }
    if (PteroSyncInstance::get()->disk_as_gb) {
        $disk = pteroSyncConvertToMB($disk);
    }

    return [$memory, $swap, $disk];
}

/**
 * 這次操作的對象是否為附加服務（Product Addon）。addonId 為 tblhostingaddons.id。
 */
function pteroSyncIsAddon(array $params): bool
{
    return (int)($params['addonId'] ?? 0) > 0;
}

/**
 * 面板伺服器的 external_id：一般服務為「服務編號」，附加服務為「服務編號.附加服務編號」。
 */
function pteroSyncExternalId(array $params): string
{
    $id = (string)$params['serviceid'];
    return pteroSyncIsAddon($params) ? $id . '.' . (int)$params['addonId'] : $id;
}

/**
 * 清除 WHMCS 保存的服務帳密。附加服務不可清除主服務的資料。
 */
function pteroSyncClearServiceLogin(array $params): void
{
    if (pteroSyncIsAddon($params)) return;
    Capsule::table('tblhosting')->where('id', $params['serviceid'])->update([
        'username' => '',
        'password' => '',
    ]);
}

function pteroSyncGetServer(array $params, $raw = false, $include = false)
{
    if ($include) {
        $include = '?include=' . $include;
    }
    $serverResult = pteroSyncApplicationApi($params, 'servers/external/' . pteroSyncExternalId($params) . $include, [], 'GET', true);

    if ($serverResult['status_code'] === 200) {
        if ($raw) return $serverResult['attributes'];
        else return $serverResult['attributes']['id'];
    }
    if ($serverResult['status_code'] === 404) return false;

    // 逾時或授權失敗不等於「伺服器不存在」，必須分開處理，避免重複開通或誤判已刪除。
    throw new Exception('無法讀取伺服器，面板沒有正常回應，錯誤代碼：' . $serverResult['status_code'] . '。');
}

/**
 * 面板上的伺服器狀態，空字串代表可正常使用。
 * 可能的值：installing、install_failed、reinstall_failed、suspended、restoring_backup
 */
function pteroSyncServerStatus(array $serverData): string
{
    if (!empty($serverData['suspended'])) return 'suspended';
    return (string)($serverData['status'] ?? '');
}

/**
 * 面板帳號與 WHMCS 客戶的關係：linked（已綁定）、admin（面板管理員）、unlinked（未綁定）
 */
function pteroSyncAccountState(array $params, array $userAttributes): string
{
    if (($userAttributes['root_admin'] ?? true) !== false) return 'admin';
    $clientId = (string)($params['clientsdetails']['client_id'] ?? $params['userid'] ?? '');
    if ($clientId !== '' && (string)($userAttributes['external_id'] ?? '') === $clientId) return 'linked';
    return 'unlinked';
}

/**
 * 整理資源用量，上限為 0 代表不限制。
 */
function pteroSyncResourceUsage(array $serverData, array $serverState): array
{
    $used = $serverState['attributes']['resources'] ?? [];
    $limits = $serverData['limits'] ?? [];
    $mb = 1024 * 1024;
    return [
        'cpu' => ['used' => round((float)($used['cpu_absolute'] ?? 0), 1), 'limit' => (int)($limits['cpu'] ?? 0)],
        'memory' => ['used' => (int)round(($used['memory_bytes'] ?? 0) / $mb), 'limit' => (int)($limits['memory'] ?? 0)],
        'disk' => ['used' => (int)round(($used['disk_bytes'] ?? 0) / $mb), 'limit' => (int)($limits['disk'] ?? 0)],
    ];
}

function pteroSyncCsrfToken(): string
{
    if (empty($_SESSION['pterosync_token']) || !is_string($_SESSION['pterosync_token'])) {
        $_SESSION['pterosync_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['pterosync_token'];
}

/**
 * 會改變伺服器的操作，只接受從客戶中心頁面送出的 POST 請求。
 */
function pteroSyncRequireCsrf(): void
{
    $sent = $_POST['pterosync_token'] ?? '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($sent) || !hash_equals(pteroSyncCsrfToken(), $sent)) {
        pteroSyncreturnJsonMessage('INVALID_TOKEN', 403);
    }
}

/**
 * 客戶能否自行綁定：既有面板帳號的 Email 要和 WHMCS 客戶相同，且沒有綁定到另一位仍存在的客戶。
 */
function pteroSyncCanSelfLink(array $params, array $userAttributes): bool
{
    if (PteroSyncInstance::get()->enable_client_self_link !== true) return false;
    if (pteroSyncAccountState($params, $userAttributes) !== 'unlinked') return false;

    $email = strtolower((string)($params['clientsdetails']['email'] ?? ''));
    if ($email === '' || $email !== strtolower((string)($userAttributes['email'] ?? ''))) return false;

    $owner = (string)($userAttributes['external_id'] ?? '');
    return !ctype_digit($owner) || !Capsule::table('tblclients')->where('id', (int)$owner)->first();
}

/**
 * 讀取綁定驗證紀錄。以面板帳號為單位，換瀏覽器或換客戶帳號都不能重新計算次數。
 */
function pteroSyncLinkRecord(string $name): array
{
    $row = Capsule::table('tbltransientdata')->where('name', $name)->orderBy('id')->first();
    $data = $row ? json_decode($row->data, true) : null;
    return [$row, is_array($data) ? $data : []];
}

/**
 * 寫入紀錄。只有資料和讀取時相同才會成功，避免同時送出多個請求來繞過次數限制。
 */
function pteroSyncSaveLinkRecord(string $name, ?object $row, array $data): bool
{
    $values = ['data' => json_encode($data), 'expires' => time() + 86400];
    if ($row) {
        return Capsule::table('tbltransientdata')->where('id', $row->id)->where('data', $row->data)->update($values) === 1;
    }

    $id = Capsule::table('tbltransientdata')->insertGetId(['name' => $name] + $values);
    if ((int)Capsule::table('tbltransientdata')->where('name', $name)->orderBy('id')->first()->id === (int)$id) return true;
    Capsule::table('tbltransientdata')->where('id', $id)->delete();
    return false;
}

/**
 * 寄出綁定驗證碼。
 *
 * WHMCS 客戶可以在客戶中心看到寄給自己的信件，也能新增收取副本的聯絡人。
 * 驗證碼必須只出現在信箱裡，才能證明客戶擁有這個 Email，所以不留下郵件紀錄，也不寄副本；
 * 無法確認這兩點時視為失敗，呼叫端會讓驗證碼失效。
 */
function pteroSyncSendLinkCode(array $params, string $code): bool
{
    global $_LANG;

    $clientId = (int)($params['clientsdetails']['client_id'] ?? $params['userid']);
    $email = strtolower($params['clientsdetails']['email']);
    $sent = null;
    $active = true;

    add_hook('PreEmailSendReduceRecipients', 1, function () use (&$active) {
        if ($active) return ['cc' => [], 'bcc' => []];
    });
    add_hook('EmailPreLog', 1, function ($vars) use (&$active, &$sent, $code) {
        if (!$active || !str_contains((string)($vars['message'] ?? ''), $code)) return;
        $sent = $vars;
        return ['abortLogging' => true];
    });

    $result = localAPI('SendEmail', [
        'customtype' => 'product',
        'id' => $params['serviceid'],
        'customsubject' => $_LANG['LINK_EMAIL_SUBJECT'],
        'custommessage' => '<p>' . $_LANG['LINK_EMAIL_INTRO'] . '</p><p style="font-size:24px"><strong>' . $code . '</strong></p><p>' . $_LANG['LINK_EMAIL_WARNING'] . '</p>',
    ]);
    $active = false;

    $logged = Capsule::table('tblemails')->where('userid', $clientId)->where('message', 'like', '%' . $code . '%')->delete();
    $problem = '';
    if (($result['result'] ?? '') !== 'success') {
        $problem = '寄信失敗：' . ($result['message'] ?? '');
    } elseif ($logged) {
        $problem = '驗證信被寫入郵件紀錄，已刪除';
    } elseif ($sent === null) {
        $problem = '無法確認驗證信的收件人';
    } elseif (!str_contains(strtolower((string)$sent['to']), $email) || str_contains((string)$sent['to'], ',')) {
        $problem = '收件人與客戶 Email 不同';
    } else {
        $copies = strtolower(($sent['cc'] ?? '') . ',' . ($sent['bcc'] ?? ''));
        foreach (Capsule::table('tblcontacts')->where('userid', $clientId)->pluck('email') as $contact) {
            if ($contact !== '' && str_contains($copies, strtolower($contact))) $problem = '驗證信會寄副本給聯絡人';
        }
    }

    if ($problem !== '') {
        logModuleCall('PteroSync-WHMCS', '寄送綁定驗證碼', ['serviceid' => $params['serviceid']], $problem);
    }
    return $problem === '';
}

function pteroSyncRequestLinkCode($params, $serverData, $serverState)
{
    $user = $serverData['relationships']['user']['attributes'];
    if (!pteroSyncCanSelfLink($params, $user)) pteroSyncreturnJsonMessage('LINK_NOT_ALLOWED', 403);

    $name = 'pterosync_link_' . $user['id'];
    [$row, $record] = pteroSyncLinkRecord($name);
    $now = time();
    $history = array_values(array_filter($record['sent'] ?? [], fn($time) => $time > $now - 86400));
    if ($history && end($history) > $now - 60) pteroSyncreturnJsonMessage('LINK_WAIT', 429);
    if (count($history) >= 5) pteroSyncreturnJsonMessage('LINK_LIMIT', 429);

    $code = str_pad((string)random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
    $history[] = $now;
    $record = [
        'hash' => password_hash($code, PASSWORD_DEFAULT),
        'client' => (string)($params['clientsdetails']['client_id'] ?? $params['userid']),
        'email' => strtolower($params['clientsdetails']['email']),
        'tries' => 0,
        'sent' => $history,
    ];
    if (!pteroSyncSaveLinkRecord($name, $row, $record)) pteroSyncreturnJsonMessage('LINK_WAIT', 429);

    if (!pteroSyncSendLinkCode($params, $code)) {
        [$row, $record] = pteroSyncLinkRecord($name);
        $record['hash'] = '';
        pteroSyncSaveLinkRecord($name, $row, $record);
        pteroSyncreturnJsonMessage('LINK_SEND_FAILED', 502);
    }
    pteroSyncreturnJsonMessage('LINK_CODE_SENT');
}

function pteroSyncConfirmLinkCode($params, $serverData, $serverState)
{
    $user = $serverData['relationships']['user']['attributes'];
    if (!pteroSyncCanSelfLink($params, $user)) pteroSyncreturnJsonMessage('LINK_NOT_ALLOWED', 403);

    $code = is_string($_POST['code'] ?? null) ? preg_replace('/\s+/', '', $_POST['code']) : '';
    if (!preg_match('/^\d{8}$/', $code)) pteroSyncreturnJsonMessage('LINK_CODE_INVALID', 400);

    $name = 'pterosync_link_' . $user['id'];
    [$row, $record] = pteroSyncLinkRecord($name);
    if (!$row || empty($record['hash']) || $record['tries'] >= 5 || end($record['sent']) < time() - 900
        || $record['client'] !== (string)($params['clientsdetails']['client_id'] ?? $params['userid'])
        || $record['email'] !== strtolower($params['clientsdetails']['email'])) {
        pteroSyncreturnJsonMessage('LINK_CODE_EXPIRED', 400);
    }

    // 先記錄次數再比對；驗證碼正確時一併作廢，只能使用一次。
    $record['tries']++;
    $valid = password_verify($code, $record['hash']);
    if ($valid) $record['hash'] = '';
    if (!pteroSyncSaveLinkRecord($name, $row, $record)) pteroSyncreturnJsonMessage('REQUEST_FAILED', 409);
    if (!$valid) pteroSyncreturnJsonMessage('LINK_CODE_INVALID', 400);

    $result = pterosync_LinkPanelAccount($params);
    if ($result !== 'success') {
        logModuleCall('PteroSync-WHMCS', '客戶自行綁定失敗', ['serviceid' => $params['serviceid']], $result);
        pteroSyncreturnJsonMessage('PANEL_UNAVAILABLE', 502);
    }
    pteroSyncreturnJsonMessage('LINK_DONE');
}

/**
 * 變更方案時更新伺服器。面板的回應包含客戶填寫的變數（例如 Git Token），因此只在失敗時記錄錯誤內容。
 */
function pteroSyncUpdateServer(array $params, $serverId, string $endpoint, array $data): array
{
    $result = pteroSyncApplicationApi($params, 'servers/' . $serverId . '/' . $endpoint, $data, 'PATCH', true);
    if ($result['status_code'] !== 200) {
        pteroSyncLog('變更方案失敗', 'servers/' . $serverId . '/' . $endpoint, [
            'status_code' => $result['status_code'],
            'errors' => $result['errors'] ?? [],
        ]);
    }
    return $result;
}

/**
 * 變更方案後的啟動設定；不需要更新時回傳 null。
 * 執行環境（Egg）相同時，保留客戶目前的變數、映像檔與啟動指令；執行環境不同時，改用新環境的預設值。
 */
function pteroSyncUpgradeStartup(array $params, array $serverData, int $eggId, array $egg): ?array
{
    $sameEgg = $eggId === (int)$serverData['egg'];
    $container = $serverData['container'];
    $purchased = fn($key) => ($params['configoptions'][$key] ?? '') !== '' ? (string)$params['configoptions'][$key] : null;

    $defaults = json_decode((string)pteroSyncGetOption($params, 'default_variables'), true);
    $defaults = array_filter(is_array($defaults) ? $defaults : [], function ($value) {
        return !in_array($value, PteroSyncInstance::get()->dynamic_variables);
    });

    $environment = [];
    foreach ($egg['relationships']['variables']['data'] as $variable) {
        $attr = $variable['attributes'];
        $name = $attr['env_variable'];

        if ($sameEgg && array_key_exists($name, $container['environment'])) {
            // 客戶加購的選項優先；客戶不能自行修改的變數，才使用新方案的設定。
            $value = $purchased($attr['name']) ?? $purchased($name);
            if ($value === null && !($attr['user_editable'] ?? true)) $value = $defaults[$name] ?? null;
            $environment[$name] = (string)($value ?? $container['environment'][$name]);
            continue;
        }

        $environment[$name] = (string)(pteroSyncGetOption($params, $attr['name'])
            ?? pteroSyncGetOption($params, $name)
            ?? $defaults[$name]
            ?? $attr['default_value']);
    }

    $image = $sameEgg
        ? ($purchased('image') ?? $container['image'])
        : pteroSyncGetOption($params, 'image', $egg['docker_image']);
    $startup = pteroSyncGetOption($params, 'startup', $sameEgg ? $container['startup_command'] : $egg['startup']);

    if ($sameEgg && $image === $container['image'] && $startup === $container['startup_command']) {
        $changed = array_filter($environment, function ($value, $name) use ($container) {
            return !array_key_exists($name, $container['environment']) || (string)$container['environment'][$name] !== $value;
        }, ARRAY_FILTER_USE_BOTH);
        if (!$changed) return null;
    }

    return [
        'environment' => $environment,
        'startup' => $startup,
        'egg' => $eggId,
        'image' => $image,
        'skip_scripts' => false,
    ];
}

/**
 * 伺服器仍使用某個方案的預設名稱時，改成新方案的名稱；客戶自行取的名稱不變。
 * 名稱更新失敗不影響變更方案的結果，原因會寫入模組紀錄。
 */
function pteroSyncRenameUpgradedServer(array $params, array $serverData): void
{
    $field = 'configoption' . (array_search('server_name', pterosync_ConfigKeys(), true) + 1);
    $name = trim((string)($params[$field] ?? ''));
    if ($name === '' || $name === $serverData['name']) return;

    $planNames = [];
    foreach (Capsule::table('tblproducts')->where('servertype', 'pterosync')->pluck($field) as $planName) {
        $planNames[] = trim((string)$planName);
    }
    if (!in_array($serverData['name'], $planNames, true)) return;

    pteroSyncUpdateServer($params, $serverData['id'], 'details', [
        'name' => $name,
        'user' => $serverData['user'],
        'external_id' => $serverData['external_id'],
        'description' => $serverData['description'] ?? '',
    ]);
}

function pteroSyncGetServerVariables(array $params, $serverId)
{
    $data = pteroSyncClientApi($params, 'servers/' . $serverId . '/startup', [], 'GET', true);
    if ($data['status_code'] === 200) {
        return [$data['data'], $data['meta']];
    } else if ($data['status_code'] === 500) {
        throw new Exception('無法讀取伺服器：面板發生錯誤，請查看面板紀錄。');
    }
    return false;
}

function pteroSyncGetClientServer($params, $serverId)
{
    $serverResult = pteroSyncClientApi($params, 'servers/' . $serverId . '?include=subusers', [], 'GET', true);

    if ($serverResult['status_code'] === 200) {
        return $serverResult['attributes'];
    } else if ($serverResult['status_code'] === 500) {
        throw new Exception('無法讀取伺服器：面板發生錯誤，請查看面板紀錄。');
    }
    return false;
}

function pteroSyncGenerateUsername($length = 8)
{
    $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $charactersLength = strlen($characters);
    $randomString = '';
    for ($i = 0; $i < $length; $i++) {
        $randomString .= $characters[random_int(0, $charactersLength - 1)];
    }
    return $randomString;
}

function pteroSyncConvertToMB($input)
{
    if ($input == 0 || $input == '') return $input;
    return $input * 1024;
}

function pteroSyncGetNodeAllocations($params, $serverNode)
{

    $node = [];
    $allocations = [];
    $nodes = pteroSyncApplicationApi($params, 'nodes?include=allocations');
    if ($nodes) {
        foreach ($nodes['data'] as $nodeData) {
            $node = $nodeData['attributes'];
            if ($node['id'] == $serverNode) {
                $allocations = $node['relationships']['allocations']['data'];
                break;
            }
        }
    }
    if (!$allocations){
        throw new Exception('節點 ' . $serverNode . ' 沒有任何連接埠，請先在面板新增。');
    }
    PteroSyncInstance::get()->node_allocations = $allocations;
    PteroSyncInstance::get()->node = $node;
}

function pteroSync_calculatePortRange($serverPortRange, $offset)
{
    // Extract the start and end of the SERVER_PORT range
    [$start, $end] = explode('-', $serverPortRange);

    // Calculate new start and end by adding the offset
    $newStart = ($start + $offset);
    $newEnd = $end + $offset;

    // Return the new range as a string
    return $newStart . '-' . $newEnd;
}

function pteroSyncMakeIParray()
{
    $ips = [];
    if (PteroSyncInstance::get()->dedicated_ip) {
        $serverIp = PteroSyncInstance::get()->server_ip;
        $ipsToRemove = [];

        foreach (PteroSyncInstance::get()->node_allocations as $allocation) {
            $attr = $allocation['attributes'];
            if ($attr['assigned'] == 1 && $serverIp != $attr['ip']) {
                $ipsToRemove[] = $attr['ip'];
            }
        }

        $allocations = array_filter(PteroSyncInstance::get()->node_allocations, function ($allocation) use ($ipsToRemove) {
            return !in_array($allocation['attributes']['ip'], $ipsToRemove);
        });

        PteroSyncInstance::get()->node_allocations = array_values($allocations);
    }

    foreach (PteroSyncInstance::get()->node_allocations as $allocation) {
        $attr = $allocation['attributes'];
        $ip = $attr['ip'];
        $ips[$ip][] = [
            'port' => $attr['port'],
            'assigned' => $attr['assigned'],
            'id' => $attr['id']
        ];
    }

    // Sort ports in ascending order for each IP
    foreach ($ips as &$ports) {
        usort($ports, function ($a, $b) {
            return $a['port'] <=> $b['port'];
        });
    }

    return $ips;
}


function pteroSyncProcessAllocations($eggData, $ports)
{
    $variables = [];
    foreach ($eggData['attributes']['relationships']['variables']['data'] as $val) {
        $attr = $val['attributes'];
        $var = $attr['env_variable'];
        if (isset($ports[$var])) {
            $variables[$var] = $ports[$var];
        }
    }

//    if (PteroSyncInstance::get()->server_port_offset > 0) {
//        $offset = PteroSyncInstance::get()->server_port + PteroSyncInstance::get()->server_port_offset;
//        $variables = array_merge(['SERVER_PORT_OFFSET' => $offset . '-' . $offset], $variables);
//    }

    if (isset($ports['EXTRA_ALLOCATION'])) {
        $extra = $ports['EXTRA_ALLOCATION'];
        $parts = explode(":", $extra);

        if (count($parts) > 1) {
            $times = end($parts);
            $lastColonPos = strrpos($extra, ':');
            if ($lastColonPos !== false) {
                $modifiedString = substr($extra, 0, $lastColonPos);
            } else {
                $modifiedString = $extra;
            }
        } else {
            $times = 1;
            $modifiedString = $extra;
        }
        for ($i = 0; $i < $times; $i++) {
            $variables['EXTRA_ALLOCATION' . $i] = $modifiedString;
        }
    }
    PteroSyncInstance::get()->variables = $variables;
}

function pteroSyncfindFreePortsForVariables($ips_data, &$variables)
{
    foreach ($ips_data as $ip => $ports) {
        $allocatedPorts = []; // Track allocated ports per IP
        $freePorts = [];
        $foundAll = true;

        foreach ($variables as $var => $range) {
            list($start, $end) = explode('-', $range);
            $start = (int) $start;
            $end = (int) $end;
            $foundPort = false;

            foreach ($ports as $port) {
                if ($port['assigned'] == 1) continue; // Skip assigned ports

                if (!isset($allocatedPorts[$port['id']]) && $port['port'] >= $start && $port['port'] <= $end) {
                    $port['ip'] = $ip;
                    $freePorts[$var] = $port;
                    $allocatedPorts[$port['id']] = $port['port'];
                    $foundPort = true;


//                    if ($var === 'SERVER_PORT' && !isset($variables['SERVER_PORT_OFFSET']) && PteroSyncInstance::get()->server_port_offset > 0) {
//                        $offsetValue = $port['port'] + PteroSyncInstance::get()->server_port_offset;
//
//                        PteroSyncInstance::get()->addFileLog([
//                            'offset' => $offsetValue,
//                            'port' => $port['port']
//                        ], 'New server port found!');
//
//                        // Find a matching offset port in the available ports
//                        foreach ($ports as $offsetPort) {
//                            if ($offsetPort['port'] == $offsetValue && !$offsetPort['assigned']) {
//                                $offsetPort['ip'] = $ip;
//                                $freePorts['SERVER_PORT_OFFSET'] = $offsetPort;
//                                break;
//                            }
//                        }
//                    }

                    break; // Stop searching once a valid port is found for this variable
                }
            }

            if (!$foundPort) {
                $foundAll = false;
                break;
            }
        }

        if ($foundAll) {
            return $freePorts;
        }
    }

    return [];
}

function pteroSyncfindFreePortsForAllVariablesOnIP($ports, $variables, $_SERVER_IP)
{
    $freePorts = [];
    $foundAll = true;

    $allocatedPorts = []; // Store allocated ports

    foreach ($variables as $var => $range) {
        list($start, $end) = explode('-', $range);
        $foundPort = false;

        foreach ($ports as $port) {
            if ($port['assigned'] == 1) continue;
            if (!isset($allocatedPorts[$port['id']])) {
                if ($port['port'] >= $start && $port['port'] <= $end) {
                    $port['ip'] = $_SERVER_IP;
                    $freePorts[$var] = $port;
                    $allocatedPorts[$port['id']] = $port['port']; // Store allocated port to prevent reuse
                    $foundPort = true;
                    break;
                }
            }


        }

        if (!$foundPort) {
            $foundAll = false;
            break;
        }
    }

    if ($foundAll) {
        return $freePorts;
    } else {
        return [];
    }
}

function pteroSyncSetServerPortVariables(&$variables, $serverPort, $ips, $isRange = false)
{
    $serverPortValue = $isRange ? $serverPort : $serverPort . '-' . $serverPort;
    $serverPortArray = ['SERVER_PORT' => $serverPortValue];
    $serverPortOffsetArray = [];
//    if (isset($variables['SERVER_PORT_OFFSET'])) {
//        unset($variables['SERVER_PORT_OFFSET']);
//        if (!$isRange) {
//            $offset = $serverPort + PteroSyncInstance::get()->server_port_offset;
//            $serverPortOffsetArray = ['SERVER_PORT_OFFSET' => $offset . '-' . $offset];
//        }
//    }
    $variables = array_merge($serverPortArray, $serverPortOffsetArray, $variables);
    return pteroSyncfindFreePortsForVariables($ips, $variables);
}

function pteroSyncfindPorts($ports, $ips)
{

    $_SERVER_IP = PteroSyncInstance::get()->server_ip;
    $_SERVER_PORT = PteroSyncInstance::get()->server_port;
    $variables = PteroSyncInstance::get()->variables;
    //check if we need server port offset
    //if so we add it here

//    if (PteroSyncInstance::get()->server_port_offset > 0) {
//        $offset = $_SERVER_PORT + PteroSyncInstance::get()->server_port_offset;
//        $variables = array_merge(['SERVER_PORT_OFFSET' => $offset . '-' . $offset], $variables);
//    }

//    //first we are checking for possible ips for the given IP.
//    $foundPorts = pteroSyncfindFreePortsForAllVariablesOnIP($ips[$_SERVER_IP], $variables, $_SERVER_IP);
//    //if we can't find that we are trying to find ip with the same port that is given by pterodactyl panel.
//    if (!$foundPorts) {
//        $foundPorts = pteroSyncSetServerPortVariables($variables, $_SERVER_PORT, $ips);
//    }


    //if not we are trying to find any ip in the server port range.
    $foundPorts = pteroSyncSetServerPortVariables($variables, $ports['SERVER_PORT'], $ips, true);


    PteroSyncInstance::get()->addFileLog([
        'foundedPorts' => json_encode($foundPorts),
        'variables' => json_encode($variables),
        'ports' => json_encode($ports),
        'ips' => json_encode($ips),
        'server_port' => $_SERVER_PORT,
        'server_ip' => $_SERVER_IP,
        'server_ip_ports' => json_encode($ips[$_SERVER_IP] ?? [])
    ], '連接埠搜尋結果');
    return $foundPorts;
}

function pteroSyncGetCustomFieldId($params)
{
    // 自訂欄位屬於主商品，附加服務以 external_id 對應伺服器即可。
    if (pteroSyncIsAddon($params)) return 0;
    $customFieldExists = Capsule::table('tblcustomfields')
        ->where('relid', $params['packageid'])
        ->where('fieldname', 'UUID (Server ID)')
        ->where('type', 'product')
        ->first();
    if ($customFieldExists) {
        $customFieldId = $customFieldExists->id;
    }
    if (!$customFieldExists) {
        Capsule::table('tblcustomfields')->insert([
            'type' => 'product',
            'relid' => $params['packageid'],
            'fieldname' => 'UUID (Server ID)',
            'fieldtype' => 'text',
            'adminonly' => 'on'
        ]);
        $customFieldId = Capsule::getPdo()->lastInsertId();
    }
    return $customFieldId;
}

function pteroSyncUpdateCustomField($params, $customFieldId, $serverId)
{
    if (pteroSyncIsAddon($params)) return;
    Capsule::table('tblcustomfieldsvalues')
        ->updateOrInsert(
            ['fieldid' => $customFieldId, 'relid' => $params['serviceid']],
            ['value' => $serverId]
        );
}

function pteroSyncReturnJson($data, $code = 200)
{
    header(sprintf('HTTP/%s %s', '1.1', $code), true, $code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit();
}

function pteroSyncreturnJsonMessage($message, $code = 200)
{
    global $_LANG;
    pteroSyncReturnJson([
        'message' => $_LANG[$message] ?? $message
    ], $code);
}

function pteroSyncStartServer($params, $serverData, $serverState)
{
    $serverId = $serverData['identifier'];

    if ($serverState == 'running' || $serverState == 'starting') {
        pteroSyncreturnJsonMessage('SERVER_RESTARTED', 200);
    }
    $endpoint = 'servers/' . $serverId . '/power';
    $power = pteroSyncClientApi($params, $endpoint, [
        'signal' => 'start'
    ], 'POST');

    if ($power['status_code'] == 204) {
        pteroSyncReturnJson([
            'state' => 'starting'
        ], 200);
    }
    pteroSyncreturnJsonMessage('SERVER_COULD_NOT_START', 400);
    die();
}

function pteroSyncRestartServer($params, $serverData, $serverState)
{
    $serverId = $serverData['identifier'];

    if ($serverState == 'starting') {
        pteroSyncreturnJsonMessage('SERVER_RESTARTED', 200);
    }
    $endpoint = 'servers/' . $serverId . '/power';
    $power = pteroSyncClientApi($params, $endpoint, [
        'signal' => 'restart'
    ], 'POST');
    if ($power['status_code'] == 204) {
        pteroSyncReturnJson([
            'state' => 'starting'
        ], 200);
    }
    pteroSyncreturnJsonMessage('SERVER_COULD_NOT_RESTART', 400);
    die();
}

function pteroSyncStopServer($params, $serverData, $serverState)
{
    $serverId = $serverData['identifier'];

    if ($serverState == 'offline' || $serverState == 'stopping') {
        pteroSyncreturnJsonMessage('SERVER_STOPPED', 200);
    }
    $endpoint = 'servers/' . $serverId . '/power';
    $power = pteroSyncClientApi($params, $endpoint, [
        'signal' => 'stop'
    ], 'POST');
    if ($power['status_code'] == 204) {
        pteroSyncReturnJson([
            'state' => 'stopping'
        ], 200);
    }
    pteroSyncreturnJsonMessage('SERVER_COULD_NOT_STOP', 400);
    die();
}

function pteroSyncKillServer($params, $serverData, $serverState)
{
    $serverId = $serverData['identifier'];

    if ($serverState == 'offline' || $serverState == 'stopping') {
        pteroSyncreturnJsonMessage('SERVER_STOPPED', 200);
    }
    $endpoint = 'servers/' . $serverId . '/power';
    $power = pteroSyncClientApi($params, $endpoint, [
        'signal' => 'kill'
    ], 'POST');
    if ($power['status_code'] == 204) {
        pteroSyncReturnJson([
            'state' => 'stopping'
        ], 200);
    }
    pteroSyncreturnJsonMessage('SERVER_COULD_NOT_STOP', 400);
    die();
}

function pteroSyncServerState($params, $serverData, $serverState)
{
    $data = [
        'state' => $serverState,
        'status' => pteroSyncServerStatus($serverData),
    ];
    if (PteroSyncInstance::get()->show_resource_usage) {
        $data['usage'] = $params['resourceUsage'] ?? null;
    }
    pteroSyncReturnJson($data, 200);
}

function pteroSyncSaveServerVariables($params, $serverData, $serverState)
{

    global $_LANG;

    if (!$params['allowSettingsEdit']) {
        pteroSyncReturnJson([
            'message' => $_LANG['SERVER_SETTINGS_EDIT_NOT_ALLOWED']
        ], 400);
    }

    $serverId = $serverData['id'];
    $environment = $serverData['container']['environment'];
    // 只接受面板標記為「使用者可編輯」的變數，忽略其他送來的欄位。
    $variables = pteroSyncGetServerVariables($params, $serverData['uuid']);
    $data = $environment;
    foreach ($variables ? $variables[0] : [] as $variable) {
        $attr = $variable['attributes'];
        $name = $attr['env_variable'];
        if (!empty($attr['is_editable']) && isset($_POST[$name]) && is_string($_POST[$name])) {
            $data[$name] = $_POST[$name];
        }
    }

    $result = pteroSyncApplicationApi($params, 'servers/' . $serverId . '/startup', [
        'startup' => $serverData['container']['environment']['STARTUP'],
        'egg' => $serverData['egg'],
        'image' => $serverData['container']['image'],
        'environment' => $data,
        'skip_scripts' => false,
    ], 'PATCH');
    if ($result['status_code'] == 200) {
        pteroSyncReturnJson([
            'message' => $_LANG['changessavedsuccessfully']
        ], 200);
    }

    $errors = [
        'errors' => [],
        'message' => $_LANG['genericerror']['title']
    ];
    if (isset($result['errors'])) {
        foreach ($result['errors'] as $error) {
            $errors['errors'][] = [
                'input' => str_replace('environment.', '', $error['meta']['source_field']),
                'message' => $error['detail']
            ];
        }
    }
    pteroSyncReturnJson($errors, 400);
}

function pteroSyncSaveServerStartup($params, $serverData, $serverState)
{

}

function pteroSyncGenerateServerStatusArray($server, $serverStatusType)
{

    $environment = $server['container']['environment'];
    $useQueryPort = isset($environment['QUERY_PORT']);
    $serverAllocations = $server['relationships']['allocations']['data'];

    pteroSync_getServerIPAndPort($serverAllocations, $server['allocation']);
    if (!PteroSyncInstance::get()->show_server_information || $serverStatusType === "off") {
        return [false, '', false];
    }

    $address = PteroSyncInstance::get()->server_ip;
    if (PteroSyncInstance::get()->server_alias_ip !== false) {
        $address = PteroSyncInstance::get()->server_alias_ip;
    }

    $queryPort = PteroSyncInstance::get()->server_port;
    if ($useQueryPort) {
        $queryPort = $environment['QUERY_PORT'];
    }

    if (!in_array($serverStatusType, ['egg', 'nest'])) {
        $serverStatusType = 'nest';
    }

    $name = strtolower($server['relationships'][$serverStatusType]['attributes']['name']);
    $name = explode(' ', $name);
    $game = $name[0] ?? false;
    if (isset($name[1]) && $name[1] != 'servers') {
        $game .= ' ' . $name[1];
    }
    $gameEngine = match ($game) {
        'minecraft' => 'minecraft',
        'samp' => 'samp',
        'mta' => 'mta',
        'fivem' => 'fivem',
        'palworld' => 'palworld',
        'arma 3', 'arma3' => 'arma3',
        default => 'source'
    };
    return [$gameEngine, $address, $queryPort];
}

/**
 * 商品設定「客戶可見的連線資訊」（configoption19）。沒有設定或不認得的值，一律視為不顯示。
 */
function pteroSyncShowsIp($setting): bool
{
    return in_array($setting, ['ip', 'both'], true);
}

function pteroSyncShowsSftp($setting): bool
{
    return in_array($setting, ['sftp', 'both'], true);
}

function pteroSync_updateServerDomain($params)
{
    if (pteroSyncIsAddon($params)) return;
    // WHMCS 會在服務清單與帳單顯示 domain 欄位，不公開 IP 時不寫入，並清掉先前寫入的位址。
    if (!pteroSyncShowsIp($params['configoption19'] ?? '')) {
        if (preg_match('/^[^\s\/]+:\d+$/', (string)($params['domain'] ?? ''))) {
            Capsule::table('tblhosting')
                ->where('id', $params['serviceid'])
                ->where('userid', $params['userid'])
                ->update(['domain' => '']);
        }
        return;
    }
    try {
        $serverIp = PteroSyncInstance::get()->server_ip;
        $serverPort = PteroSyncInstance::get()->server_port;
        if (PteroSyncInstance::get()->server_alias_ip !== false) {
            $serverIp = PteroSyncInstance::get()->server_alias_ip;
        }
        Capsule::table('tblhosting')
            ->where('id', $params['serviceid'])
            ->where('userid', $params['userid'])
            ->update(array('domain' => $serverIp . ":" . $serverPort));
    } catch (Exception $e) {
        return $e->getMessage() . "<br />" . $e->getTraceAsString();
    }
}

function pteroSync_getServerIPAndPort($allocations, $allocation)
{

    foreach ($allocations as $allocationData) {
        if ($allocationData['attributes']['id'] == $allocation) {
            PteroSyncInstance::get()->server_ip = $allocationData['attributes']['ip'];
            if (PteroSyncInstance::get()->use_alias_ip && $allocationData['attributes']['alias'] != '') {
                PteroSyncInstance::get()->server_alias_ip = $allocationData['attributes']['alias'];
            }
            PteroSyncInstance::get()->server_port = $allocationData['attributes']['port'];
            break;
        }
    }
}

function pterosync_validateThreads($threads)
{
    //same validation from Pterodactyl panel
    //app\Models\Server.php
    $pattern = '/^[0-9-,]+$/';
    if (preg_match($pattern, $threads)) {
        return $threads;
    }
    return null;
}
