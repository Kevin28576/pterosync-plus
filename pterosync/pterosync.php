<?php
//TODO handle when egg_id and nest_id is changed
//TODO make it optional to reinstall the server when egg_id or nest_id is changed or both.
//TODO make so the client can change the product from given list.
//Example: Each product will have an option to select products
//Where user can choose from those products to Swap/Change
//This will be usefull if you want to allow users to change to different product with same price.
//TODO add also option for time so they don't spam it.

if (!defined("WHMCS")) {
    die("This file cannot be accessed directly");
}

use Illuminate\Database\Capsule\Manager as Capsule;

global $_LANG, $CONFIG;

$language = strtolower(basename((string)(($_SESSION['Language'] ?? '') ?: ($CONFIG['Language'] ?? '') ?: 'english')));
// Load language file based on the client's language preference
if (file_exists(dirname(__FILE__) . '/lang/' . $language . '.php')) {
    include dirname(__FILE__) . '/lang/' . $language . '.php';
} else {
    include dirname(__FILE__) . '/lang/english.php'; // Fallback to English
}
$_LANG = array_merge($keys, $_LANG);


include_once dirname(__FILE__) . '/helper.php';


/*
 * Module PART
 */

function pterosync_MetaData()
{
    return [
        "DisplayName" => "Ptero Sync",
        "APIVersion" => "1.1",
        "RequiresServer" => true,
    ];
}

function pterosync_loadLocations($params): array
{
    $data = pteroSyncApplicationApi($params, 'locations');
    $list = [];
    if ($data['status_code'] == 200) {
        $locations = $data['data'];
        foreach ($locations as $location) {
            $attr = $location['attributes'];
            $list[$attr['id']] = ucfirst($attr['short']);
        }
    }
    return $list;
}

function pterosync_loadEggs($params)
{
    $eggs = [];
    if (isset($_SESSION['nests'])) {
        $nests = $_SESSION['nests'];
        foreach ($nests as $nest) {
            $attr = $nest['attributes'];
            $nestId = $attr['id'];
            foreach ($attr['relationships']['eggs']['data'] as $egg) {
                $attr = $egg['attributes'];
                $eggs[$attr['id']] = $attr['name'] . ' (' . $nestId . ')';
            }
        }
    }
    return $eggs;
}

function pterosync_loadNests($params)
{
    $data = pteroSyncApplicationApi($params, 'nests?include=eggs');
    $list = [];
    if ($data['status_code'] == 200) {
        $nests = $data['data'];
        foreach ($nests as $nest) {
            $attr = $nest['attributes'];
            $nestId = $attr['id'];
            $list[$nestId] = $attr['name'];
        }
        $_SESSION['nests'] = $nests;
    }

    return $list;
}

function pterosyncAddHelpTooltip($message, $link)
{

    if ($link === '') {
        return sprintf('<span data-toggle="tooltip" title="%s">說明</span>', htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));
    }
    if ($link == "ports-ranges") {
        $link = 'https://github.com/wohahobg/pterosync/wiki/Ports-Ranges';
    } elseif ($link == "default-variables") {
        $link = 'https://github.com/wohahobg/pterosync/wiki/Default-Variables';
    } else {
        $link = 'https://github.com/wohahobg/pterosync/wiki/General-Information#' . $link;
    }
    // Use htmlspecialchars to encode special characters
    $encodedMessage = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');
    return sprintf('<a href="%s" target="_blank" data-toggle="tooltip" data-html="true" title="%s">說明</a>', $link, $encodedMessage);
}

function pterosync_ConfigKeys()
{
    return [
        "cpu",
        "disk",
        "memory",
        "swap",
        "location_id",
        "dedicated_ip",
        "nest_id",
        "io",
        "egg_id",
        "startup",
        "image",
        "databases",
        "server_name",
        "oom_disabled",
        "backups",
        "allocations",
        "ports_ranges",
        "default_variables",
        "connection_info",
        "feature_limits",
        "hide_server_status",
        "threads",
        "allow_server_configuration_edit",
        "dedicated_port",
    ];
}

function pterosync_ConfigOptions()
{
    $diskConfig = PteroSyncInstance::get()->disk_as_gb;
    $diskTitle = $diskConfig ? "磁碟空間（GB）" : "磁碟空間（MB）";
    $diskDescription = "分配給伺服器的磁碟空間，數值單位為 " . ($diskConfig ? "GB。" : "MB。");
    $diskDefault = $diskConfig ? 10 : 10240; // 10 GB or 10240 MB

    $memoryConfig = PteroSyncInstance::get()->memory_as_gb;
    $memoryTitle = $memoryConfig ? "記憶體（GB）" : "記憶體（MB）";
    $memoryDescription = "分配給伺服器的記憶體，數值單位為 " . ($memoryConfig ? "GB。" : "MB。");
    $memoryDefault = $memoryConfig ? 1 : 1024; // 1 GB or 1024 MB

    $swapConfig = PteroSyncInstance::get()->swap_as_gb;
    $swapTitle = $swapConfig ? "Swap（GB）" : "Swap（MB）";
    $swapDescription = "分配給伺服器的 Swap 空間，數值單位為 " . ($swapConfig ? "GB。" : "MB。");
    $swapDefault = $swapConfig ? 0.5 : 512; // 1 GB or 1024 MB

    $portDescription = "設定各用途的連接埠範圍，系統會在同一個 IP 底下自動尋找可用的連接埠。各範圍不可重疊，且一定要有 SERVER_PORT。格式：{\"SERVER_PORT\": \"起始-結束\", \"QUERY_PORT\": \"起始-結束\", \"RCON_PORT\": \"起始-結束\"}。範例：{\"SERVER_PORT\": \"7777-7780\", \"QUERY_PORT\": \"27015-27020\", \"RCON_PORT\": \"27020-27030\"}。";

    return [
        "cpu" => [
            "FriendlyName" => "<style></style> CPU 上限（%）",
            "Description" => pterosyncAddHelpTooltip('分配給伺服器的 CPU，100 代表一個核心。', 'cpu-limit-'),
            "Type" => "text",
            "Size" => 25,
            "Default" => 100,
            'SimpleMode' => true,
        ],
        "disk" => [
            "FriendlyName" => $diskTitle,
            "Description" => pterosyncAddHelpTooltip($diskDescription, 'disk-space'),
            "Type" => "text",
            "Size" => 25,
            "Default" => $diskDefault,
            'SimpleMode' => true,
        ],
        "memory" => [
            "FriendlyName" => $memoryTitle,
            "Description" => pterosyncAddHelpTooltip($memoryDescription, 'memory'),
            "Type" => "text",
            "Size" => 25,
            "Default" => $memoryDefault,
            'SimpleMode' => true,
        ],
        "swap" => [
            "FriendlyName" => $swapTitle,
            "Description" => pterosyncAddHelpTooltip($swapDescription, 'swap'),
            "Type" => "text",
            "Default" => $swapDefault,
            "Size" => 25,
            'SimpleMode' => true,
        ],
        "location_id" => [
            "FriendlyName" => "Location（機房位置）",
            "Description" => pterosyncAddHelpTooltip("選擇伺服器要部署到面板上的哪個 Location。", 'location-id'),
            "Type" => "text",
            "Size" => 25,
            'SimpleMode' => true,
            'Loader' => 'pterosync_loadLocations',
        ],
        "dedicated_ip" => [
            "FriendlyName" => "獨立 IP",
            "Description" => pterosyncAddHelpTooltip("為伺服器分配獨立 IP（選填）", 'dedicated-ip'),
            "Type" => "yesno",
            "Size" => 25,
            'SimpleMode' => true,
        ],
        "nest_id" => [
            "FriendlyName" => "<span id='cNestId'></span> Nest（分類）",
            "Description" => pterosyncAddHelpTooltip("選擇伺服器所屬的 Nest，Nest 用來把同類型的伺服器分在一起。", 'nest-id'),
            "Type" => "text",
            "Size" => 25,
            'SimpleMode' => true,
            'Loader' => 'pterosync_loadNests',
        ],
        "io" => [
            "FriendlyName" => "磁碟 IO 權重",
            "Description" => pterosyncAddHelpTooltip("磁碟 IO 權重，範圍 10 到 1000", 'block-io-weight'),
            "Type" => "text",
            "Size" => 25,
            "Default" => "500",
            'SimpleMode' => true,
        ],
        "egg_id" => [
            "FriendlyName" => "<span id='cEggId'></span> Egg（執行環境）",
            "Description" => pterosyncAddHelpTooltip("選擇伺服器使用的 Egg，Egg 決定執行的程式與環境。", 'egg-id'),
            "Type" => "text",
            "Size" => 10,
            'SimpleMode' => true,
            'Loader' => 'pterosync_loadEggs',
        ],
        "startup" => [
            "FriendlyName" => "啟動指令",
            "Description" => pterosyncAddHelpTooltip("自訂啟動指令，留空則使用 Egg 的預設值（選填）", 'startup-command'),
            "Type" => "text",
            "Size" => 25,
            'SimpleMode' => true,
        ],
        "image" => [
            "FriendlyName" => "Docker 映像檔",
            "Description" => pterosyncAddHelpTooltip("自訂 Docker 映像檔，留空則使用 Egg 的預設值（選填）", 'custom-docker-image'),
            "Type" => "text",
            "Size" => 25,
            'SimpleMode' => true,
        ],
        "databases" => [
            "FriendlyName" => "資料庫數量",
            "Description" => pterosyncAddHelpTooltip("客戶可以為伺服器建立的資料庫數量（選填）", 'databases'),
            "Type" => "text",
            "Size" => 25,
            "Default" => 1,
            'SimpleMode' => true,
        ],
        "server_name" => [
            "FriendlyName" => "伺服器名稱",
            "Description" => pterosyncAddHelpTooltip("面板上顯示的伺服器名稱（選填）", 'server-name'),
            "Type" => "text",
            "Size" => 25,
            "Default" => '我的伺服器',
            'SimpleMode' => true,
        ],
        "oom_disabled" => [
            "FriendlyName" => "停用 OOM Killer",
            "Description" => pterosyncAddHelpTooltip("記憶體不足時，是否停用系統的強制結束機制（選填）", 'disable-oom-killer'),
            "Type" => "yesno",
            "Size" => 25,
            'SimpleMode' => true,
        ],
        "backups" => [
            "FriendlyName" => "備份數量",
            "Description" => pterosyncAddHelpTooltip("客戶可以為伺服器建立的備份數量（選填）", 'backups'),
            "Type" => "text",
            "Size" => 25,
            'SimpleMode' => true,
        ],
        "allocations" => [
            "FriendlyName" => "額外連接埠數量",
            "Description" => pterosyncAddHelpTooltip("客戶可以為伺服器新增的連接埠數量（選填）", 'allocations'),
            "Type" => "text",
            "Size" => 25,
            'SimpleMode' => true,
        ],
        "ports_ranges" => [
            "FriendlyName" => "連接埠範圍",
            "Description" => pterosyncAddHelpTooltip($portDescription, 'ports-ranges'),
            "Type" => "textarea",
            "Size" => 10,
            "default" => '{"SERVER_PORT": "25565-25669"}',
            'SimpleMode' => true,
        ],
        "default_variables" => [
            "FriendlyName" => "預設變數",
            "Description" => pterosyncAddHelpTooltip("以 JSON 格式設定伺服器變數的預設值。例如要把 MAX_PLAYERS 設為 30，填入 {\"MAX_PLAYERS\": 30}。", 'default-variables'),
            "Type" => "textarea",
            "default" => '{"MAX_PLAYERS": "30"}',
            "Size" => 25,
            'SimpleMode' => true,
        ],
        // 第 19 個欄位，原模組是沒有使用的 server_port_offset。順序不可變動。
        'connection_info' => [
            'FriendlyName' => "客戶可見的連線資訊",
            "Description" => pterosyncAddHelpTooltip("客戶在服務頁看得到哪些連線資訊。只影響客戶中心的顯示，面板上的 IP 與 SFTP 要另外在面板設定。", ''),
            "Type" => "dropdown",
            "Default" => "none",
            "Options" => [
                'none' => '不顯示',
                'ip' => '只顯示伺服器 IP',
                'sftp' => '只顯示 SFTP',
                'both' => '顯示伺服器 IP 與 SFTP',
            ],
            "Size" => 25,
            'SimpleMode' => true,
        ],
        "feature_limits" => [
            'FriendlyName' => "功能限制",
            "Description" => pterosyncAddHelpTooltip("面板有安裝附加元件時，用來覆寫其功能限制，必須是有效的 JSON。詳細說明請看原專案的 Wiki。", 'feature-limits'),
            "Type" => "text",
            "default" => '0',
            "Size" => 25,
            'SimpleMode' => true,
        ],
        // 這個鍵名必須保留，改掉會讓既有商品的設定失效。
        "hide_server_status" => [
            'FriendlyName' => "伺服器狀態查詢方式",
            "Description" => pterosyncAddHelpTooltip("選擇用哪個名稱判斷遊戲類型。Nest 或 Egg 的名稱必須是正確的英文，例如 Minecraft 或 Source。", 'game-server-status'),
            "Type" => "dropdown",
            "Default" => "Nest",
            "Options" => [
                'nest' => '使用 Nest 名稱',
                'egg' => '使用 Egg 名稱',
                'off' => '不顯示伺服器狀態',
            ],
            "Size" => 25,
            'SimpleMode' => true,
        ],
        //        'threads' => "Enter the specific CPU cores that this process can run on, or leave blank to allow all cores. This can be a single number, or a comma seperated list. Example: 0, 0-1,3, or 0,1,3,4."
        "threads" => [
            'FriendlyName' => "指定 CPU 核心",
            "Description" => pterosyncAddHelpTooltip("指定可以使用的 CPU 核心，留空則不限制。可填單一數字或以逗號分隔，例如 0、0-1,3 或 0,1,3,4。", 'cpu-pinning'),
            "Type" => "text",
            "Size" => 25,
            "default" => null,
            'SimpleMode' => true,
        ],
        "allow_server_configuration_edit" => [
            'FriendlyName' => "客戶修改權限",
            "Description" => pterosyncAddHelpTooltip("是否讓客戶在客戶中心修改伺服器的啟動參數與設定。", 'server-configuration-access'),
            "Type" => "dropdown",
            "Default" => "disabled",
            "Options" => [
                'disabled' => '不允許',
                'both' => '允許修改啟動參數與設定',
                'startup' => '只允許修改啟動參數',
                'settings' => '只允許修改設定',
            ],
            "Size" => 25,
            'SimpleMode' => true,
        ],
        "dedicated_port" => [
            "FriendlyName" => "固定連接埠",
            "Description" => pterosyncAddHelpTooltip("類似獨立 IP，但只保留一個連接埠。會固定使用連接埠範圍的第一個號碼，例如 SERVER_PORT 設為 27015-27020 時，固定使用 27015。", 'dedicated-port'),
            "Type" => "yesno",
            "Size" => 25,
            'SimpleMode' => true,
        ]

    ];
}

function pteroSyncGetOption(array $params, $id, $default = NULL)
{
    $options = pterosync_ConfigKeys();

    $friendlyName = $options[$id] ?? '';
    if (isset($params['A'][$friendlyName]) && $params['configoptions'][$friendlyName] !== '') {
        return $params['configoptions'][$friendlyName];
    } else if (isset($params['configoptions'][$id]) && $params['configoptions'][$id] !== '') {
        return $params['configoptions'][$id];
    } else if (isset($params['customfields'][$friendlyName]) && $params['customfields'][$friendlyName] !== '') {
        return $params['customfields'][$friendlyName];
    } else if (isset($params['customfields'][$id]) && $params['customfields'][$id] !== '') {
        return $params['customfields'][$id];
    }

    $found = false;
    $i = 0;
    foreach ($options as $key) {
        $i++;
        if ($key === $id) {
            $found = true;
            break;
        }
    }
    if ($found && isset($params['configoption' . $i]) && $params['configoption' . $i] !== '') {
        return $params['configoption' . $i];
    }
    return $default;
}

function pterosync_TestConnection(array $params)
{
    $solutions = [
        0 => "錯誤內容請看模組紀錄（Module Log）",
        401 => "請確認已填入 Application API 金鑰",
        403 => "請確認「密碼」欄位填的是 Application API 金鑰，且權限足夠",
        404 => "找不到資源，請確認面板網址",
        422 => "資料驗證失敗",
        500 => "面板發生錯誤，請查看面板紀錄",
    ];

    $err = "";
    try {
        $response = pteroSyncApplicationApi($params, 'nodes');

        if ($response['status_code'] !== 200) {
            $status_code = $response['status_code'];
            $err = "連線失敗，狀態碼：" . $status_code . "。" . ($solutions[$status_code] ?? "請看模組紀錄（Module Log）") . "。";
        } else {
            if ($response['meta']['pagination']['count'] === 0) {
                $err = "API 金鑰正確，但面板上沒有節點。";
            }
        }
    } catch (Exception $e) {
        logModuleCall("PteroSync-WHMCS", '測試連線', ['serverhostname' => $params['serverhostname'] ?? ''], $e->getMessage(), $e->getTraceAsString());
        $err = $e->getMessage();
    }

    return [
        "success" => $err === "",
        "error" => $err,
    ];
}


function pterosync_CreateAccount(array $params)
{

    try {
        PteroSyncInstance::get()->service_id = pteroSyncExternalId($params);
        $portsJson = pteroSyncGetOption($params, 'ports_ranges');
        $portsJson = trim($portsJson);
        $portsArray = [];
        if ($portsJson !== '') {
            $pattern = '/^(\d+-\d+)(,\d+-\d+)*$/';
            if (!preg_match_all($pattern, $portsJson, $matches)) {
                $portsArray = json_decode($portsJson, true);
                if (!is_array($portsArray)) {
                    throw new Exception('無法建立伺服器：連接埠範圍不是有效的 JSON 格式。');
                }
            }
        }

        $serverId = pteroSyncGetServer($params);
        if ($serverId) throw new Exception('無法建立伺服器：這個服務已經有伺服器了。');
        $customFieldId = pteroSyncGetCustomFieldId($params);

        $userResult = PteroSyncInstance::get()->getPterodactylUser($params, [
            'username' => pteroSyncGetOption($params, 'username', pteroSyncGenerateUsername()),
            'id' => $params['clientsdetails']['client_id'],
            'email' => $params['clientsdetails']['email'],
            'firstname' => $params['clientsdetails']['firstname'],
            'lastname' => $params['clientsdetails']['lastname'],
        ]);

        if ($userResult['status_code'] === 200 || $userResult['status_code'] === 201) {
            if (!isset($userResult['attributes']['id'])) {
                throw new Exception("無法取得客戶的面板帳號，原因請看模組紀錄（Module Log）。");
            }
            $userId = $userResult['attributes']['id'];
        } else {
            throw new Exception('無法建立面板帳號，錯誤代碼：' . $userResult['status_code'] . '。原因請看模組紀錄（Module Log）。');
        }

        $nestId = pteroSyncGetOption($params, 'nest_id');
        $eggId = pteroSyncGetOption($params, 'egg_id');

        $eggData = pteroSyncApplicationApi($params, 'nests/' . $nestId . '/eggs/' . $eggId . '?include=variables');
        if ($eggData['status_code'] !== 200) throw new Exception('無法讀取 Egg 資料，錯誤代碼：' . $eggData['status_code'] . '。原因請看模組紀錄（Module Log）。');

        $environment = [];
        $default_variables = pteroSyncGetOption($params, 'default_variables');
        $default_variables = json_decode($default_variables, true);

        foreach ($eggData['attributes']['relationships']['variables']['data'] as $key => $val) {
            $attr = $val['attributes'];
            $var = $attr['env_variable'];
            $default = $attr['default_value'];
            $friendlyName = pteroSyncGetOption($params, $attr['name']);
            $envName = pteroSyncGetOption($params, $attr['env_variable']);

            if (isset($friendlyName)) {
                $environment[$var] = "" . $friendlyName . "";
            } elseif (isset($envName)) {
                $environment[$var] = "" . $envName . "";
            } elseif (isset($default_variables[$var]) && !in_array($default_variables[$var], PteroSyncInstance::get()->dynamic_variables)) {
                $environment[$var] = "" . $default_variables[$var] . "";
            } else {
                $environment[$var] = "" . $default . "";
            }
        }

        if ($default_variables) {
            foreach ($default_variables as $default_variable => $default_variable_value) {
                if (in_array($default_variable_value, PteroSyncInstance::get()->dynamic_variables)) {
                    PteroSyncInstance::get()->dynamic_environment_array[$default_variable] = $default_variable_value;
                }
            }
        }

        $id = pteroSyncExternalId($params);
        $name = pteroSyncGetOption($params, 'server_name', pteroSyncGenerateUsername() . '_' . $id);
        [$memory, $swap, $disk] = pteroSyncGetMemorySwapAndDisk($params);

        $io = pteroSyncGetOption($params, 'io');
        $cpu = pteroSyncGetOption($params, 'cpu');

        $location_id = pteroSyncGetOption($params, 'location_id');
        $dedicated_ip = (bool)pteroSyncGetOption($params, 'dedicated_ip');
        $dedicated_port = (bool)pteroSyncGetOption($params, 'dedicated_port');
        PteroSyncInstance::get()->dedicated_ip = $dedicated_ip;

        if ($dedicated_port) {
            if (isset($portsArray['SERVER_PORT'])) {
                $portsData = $portsArray;
                $explode = explode('-', $portsArray['SERVER_PORT']);
                $portsData['SERVER_PORT'] = $explode[0] ?? null;
                $portsArray = $portsData;
            }
        }

        //PteroSyncInstance::get()->server_port_offset = pteroSyncGetOption($params, 'server_port_offset');

        if ($portsArray) {
            $port_range = isset($portsArray['SERVER_PORT']) ? explode(',', $portsArray['SERVER_PORT']) : [];
        } else {
            $port_range = !empty($portsJson) ? explode(',', $portsJson) : [];
        }

        $image = pteroSyncGetOption($params, 'image', $eggData['attributes']['docker_image']);
        $startup = pteroSyncGetOption($params, 'startup', $eggData['attributes']['startup']);
        $databases = pteroSyncGetOption($params, 'databases');
        $maximumAllocations = pteroSyncGetOption($params, 'allocations');
        $backups = pteroSyncGetOption($params, 'backups');
        $oom_disabled = (bool)pteroSyncGetOption($params, 'oom_disabled');

        $threads = pterosync_validateThreads(pteroSyncGetOption($params, 'threads'));

        $serverData = [
            'name' => $name,
            'user' => (int)$userId,
            'nest' => (int)$nestId,
            'egg' => (int)$eggId,
            'docker_image' => $image,
            'startup' => $startup,
            'oom_disabled' => $oom_disabled,
            'limits' => [
                'memory' => (int)$memory,
                'swap' => (int)$swap,
                'io' => (int)$io,
                'cpu' => (int)$cpu,
                'disk' => (int)$disk,
                'threads' => (string)$threads,
            ],
            'feature_limits' => [
                'databases' => $databases ? (int)$databases : null,
                'allocations' => (int)$maximumAllocations,
                'backups' => (int)$backups,
            ],
            'deploy' => [
                'locations' => [(int)$location_id],
                'dedicated_ip' => $dedicated_ip,
                'port_range' => $port_range,
            ],
            'environment' => $environment,
            'start_on_completion' => true,
            'external_id' => pteroSyncExternalId($params),
        ];

        $feature_limits = pteroSyncGetOption($params, 'feature_limits');
        $feature_limits = json_decode($feature_limits, true);
        if ($feature_limits) {
            foreach ($feature_limits as $featureName => $default) {
                $value = pteroSyncGetOption($params, $featureName, $default);
                $feature_limits[$featureName] = $value;
            }
            $serverData['feature_limits'] = array_merge($serverData['feature_limits'], $feature_limits);
        }

        $server = pteroSyncApplicationApi($params, 'servers?include=allocations', $serverData, 'POST');

        // 等待逾時時，面板可能其實已經建立完成，先查一次再判斷成敗。
        if ($server['status_code'] === 0) {
            $created = pteroSyncApplicationApi($params, 'servers/external/' . pteroSyncExternalId($params) . '?include=allocations');
            if ($created['status_code'] !== 200) throw new Exception('面板太久沒有回應。請先到面板看伺服器建好了沒，再重新開通。');
            $server = $created;
            $server['status_code'] = 201;
        }
        if ($server['status_code'] === 400) throw new Exception('找不到符合條件的節點，請檢查節點的剩餘資源。');
        if ($server['status_code'] !== 201) throw new Exception('無法建立伺服器，錯誤代碼：' . $server['status_code'] . '。原因請看模組紀錄（Module Log）。');

        $serverId = $server['attributes']['id'];
        $_SERVER_ID = $server['attributes']['uuid'];


        $serverAllocations = $server['attributes']['relationships']['allocations']['data'];
        $allocation = $server['attributes']['allocation'];
        pteroSync_getServerIPAndPort($serverAllocations, $allocation);

        $serverNode = $server['attributes']['node'];
        $foundPorts = [];

        if ($portsArray) {
            pteroSyncGetNodeAllocations($params, $serverNode);
            pteroSyncProcessAllocations($eggData, $portsArray);
        }

        if (!PteroSyncInstance::get()->variables) {
            pteroSyncLog('變數', '找不到變數。', $portsArray);
        }

        if (!PteroSyncInstance::get()->node_allocations) {
            pteroSyncLog('節點連接埠', '找不到節點的連接埠。', [$serverNode]);
        }

        if (PteroSyncInstance::get()->variables && PteroSyncInstance::get()->node_allocations) {
            $ips = pteroSyncMakeIParray();
            $foundPorts = pteroSyncfindPorts($portsArray, $ips);
        }

        if (!$foundPorts && PteroSyncInstance::get()->variables && PteroSyncInstance::get()->node_allocations) {
            pteroSyncLog('找不到可用連接埠', '找不到可用連接埠。', [
                'results' => PteroSyncInstance::get()->fetchedResults,
                'variables' => PteroSyncInstance::get()->variables
            ]);
        }

        if ($foundPorts) {
            pteroSyncLog('已找到連接埠', '已找到連接埠。', $foundPorts);
            $_SERVER_PORT_ID = $serverAllocations[0]['attributes']['id'];

            $allocationArray['allocation'] = $_SERVER_PORT_ID;
            if (isset($foundPorts['SERVER_PORT'])) {
                $allocationArray['allocation'] = $foundPorts['SERVER_PORT']['id'];
                $allocationArray['remove_allocations'] = [$_SERVER_PORT_ID];
            }

            $environment = [];
            $additional = [];
            foreach ($foundPorts as $key => $var) {
                $environment[$key] = "" . $var['port'] . "";
                $additional[] = $var['id'];
                $maximumAllocations++;
            }

            if (PteroSyncInstance::get()->getDynamicEnvironmentArray()) {
                PteroSyncInstance::get()->addFileLog(PteroSyncInstance::get()->getDynamicEnvironmentArray(), '設定動態環境變數');
                foreach (PteroSyncInstance::get()->getDynamicEnvironmentArray() as $environmentName => $variableName) {
                    if (isset($environment[$variableName])) {
                        $environment[$environmentName] = $environment[$variableName];
                    }
                }
            }
            if (isset($environment['SERVER_PORT'])) {
                unset($environment['SERVER_PORT']);
            }
            $allocationArray['add_allocations'] = $additional;

            $newServerArray = array_merge([
                'memory' => (int)$memory,
                'swap' => (int)$swap,
                'io' => (int)$io,
                'cpu' => (int)$cpu,
                'disk' => (int)$disk,
                'oom_disabled' => $oom_disabled,
                'feature_limits' => [
                    'databases' => (int)$databases,
                    'allocations' => (int)$maximumAllocations,
                    'backups' => (int)$backups,
                ],
            ], $allocationArray);

            if ($feature_limits) {
                $newServerArray['feature_limits'] = array_merge($serverData['feature_limits'], $feature_limits);
            }
            $updateResult = pteroSyncApplicationApi($params, 'servers/' . $serverId . '/build?include=allocations', $newServerArray, 'PATCH');

            if ($updateResult['status_code'] !== 200) throw new Exception('無法更新伺服器資源，錯誤代碼：' . $updateResult['status_code'] . '。原因請看模組紀錄（Module Log）。');


            $allocation = $updateResult['attributes']['allocation'];
            $serverAllocations = $updateResult['attributes']['relationships']['allocations']['data'];
            pteroSync_getServerIPAndPort($serverAllocations, $allocation);
            pteroSyncApplicationApi($params, 'servers/' . $serverId . '/startup', [
                'startup' => $server['attributes']['container']['environment']['STARTUP'],
                'egg' => $server['attributes']['egg'],
                'image' => $server['attributes']['container']['image'],
                'environment' => array_merge($serverData['environment'], $environment),
                'skip_scripts' => false,
            ], 'PATCH');

        }

        unset($params['password']);
        pteroSync_updateServerDomain($params);
        pteroSyncUpdateCustomField($params, $customFieldId, $_SERVER_ID);
        pteroSyncClearServiceLogin($params);

    } catch (Exception $err) {
        return $err->getMessage();
    }
    return 'success';
}

function pterosync_SuspendAccount(array $params)
{
    try {
        $serverId = pteroSyncGetServer($params);
        if (!$serverId) throw new Exception('無法停用：找不到伺服器。');

        $suspendResult = pteroSyncApplicationApi($params, 'servers/' . $serverId . '/suspend', [], 'POST');
        if ($suspendResult['status_code'] !== 204) throw new Exception('無法停用伺服器，錯誤代碼：' . $suspendResult['status_code'] . '。原因請看模組紀錄（Module Log）。');
    } catch (Exception $err) {
        return $err->getMessage();
    }

    return 'success';
}

function pterosync_UnsuspendAccount(array $params)
{
    try {
        $serverId = pteroSyncGetServer($params);
        if (!$serverId) throw new Exception('無法恢復：找不到伺服器。');

        $suspendResult = pteroSyncApplicationApi($params, 'servers/' . $serverId . '/unsuspend', [], 'POST');
        if ($suspendResult['status_code'] !== 204) throw new Exception('無法恢復伺服器，錯誤代碼：' . $suspendResult['status_code'] . '。原因請看模組紀錄（Module Log）。');
    } catch (Exception $err) {
        return $err->getMessage();
    }

    return 'success';
}

function pterosync_TerminateAccount(array $params)
{
    try {
        $serverId = pteroSyncGetServer($params);
        if (!$serverId) throw new Exception('無法刪除：找不到伺服器。');

        $deleteResult = pteroSyncApplicationApi($params, 'servers/' . $serverId, [], 'DELETE');
        if ($deleteResult['status_code'] !== 204) throw new Exception('無法刪除伺服器，錯誤代碼：' . $deleteResult['status_code'] . '。原因請看模組紀錄（Module Log）。');
    } catch (Exception $err) {
        return $err->getMessage();
    }

    return 'success';
}

function pterosync_ChangePassword(array $params)
{
    global $_LANG;

    try {
        if (PteroSyncInstance::get()->enable_client_area_password_changer !== true) {
            throw new Exception($_LANG['PANEL_PASSWORD_DISABLED'] ?? '目前不能在這裡改面板密碼。');
        }
        if (strlen((string)$params['password']) < 8) throw new Exception($_LANG['PANEL_PASSWORD_TOO_SHORT'] ?? '密碼至少要 8 個字元。');

        $serverData = pteroSyncGetServer($params, true);
        if (!$serverData) throw new Exception($_LANG['SERVER_NOT_FOUND']);

        $userId = $serverData['user'];
        $userResult = pteroSyncApplicationApi($params, 'users/' . $userId);
        if ($userResult['status_code'] !== 200) throw new Exception('無法讀取面板帳號，錯誤代碼：' . $userResult['status_code']);

        // 只能修改已綁定給這位 WHMCS 客戶的面板帳號，且一律不可修改面板管理員。
        $accountState = pteroSyncAccountState($params, $userResult['attributes']);
        if ($accountState === 'admin') throw new Exception($_LANG['PANEL_PASSWORD_NOT_ALLOWED'] ?? '這個帳號不能在這裡改密碼，請開服務單。');
        if ($accountState !== 'linked') {
            throw new Exception($_LANG['PANEL_ACCOUNT_LINK_FIRST'] ?? '面板帳號還沒綁定。請回到服務頁，先完成 Email 驗證再改密碼。');
        }

        $updateResult = pteroSyncApplicationApi($params, 'users/' . $serverData['user'], [
            'username' => $userResult['attributes']['username'],
            'email' => $userResult['attributes']['email'],
            'first_name' => $userResult['attributes']['first_name'],
            'last_name' => $userResult['attributes']['last_name'],

            'password' => $params['password'],
        ], 'PATCH');
        if ($updateResult['status_code'] !== 200) throw new Exception('無法修改密碼，錯誤代碼：' . $updateResult['status_code']);

        unset($params['password']);
        pteroSyncClearServiceLogin($params);
    } catch (Exception $err) {
        return $err->getMessage();
    }

    return 'success';
}

function pterosync_ChangePackage(array $params)
{

    try {

        $serverData = pteroSyncGetServer($params, true);
        if (!$serverData) throw new Exception('無法變更方案：找不到伺服器。');
        $serverId = $serverData['id'];

        [$memory, $swap, $disk] = pteroSyncGetMemorySwapAndDisk($params);

        $io = pteroSyncGetOption($params, 'io');
        $cpu = pteroSyncGetOption($params, 'cpu');
        $databases = pteroSyncGetOption($params, 'databases');
        $allocations = pteroSyncGetOption($params, 'allocations');
        $backups = pteroSyncGetOption($params, 'backups');
        $oom_disabled = (bool)pteroSyncGetOption($params, 'oom_disabled');

        $threads = pterosync_validateThreads(pteroSyncGetOption($params, 'threads'));
        $updateData = [
            'allocation' => $serverData['allocation'],
            'memory' => (int)$memory,
            'swap' => (int)$swap,
            'io' => (int)$io,
            'cpu' => (int)$cpu,
            'disk' => (int)$disk,
            'threads' => (string)$threads,
            'oom_disabled' => $oom_disabled,
            'feature_limits' => [
                'databases' => (int)$databases,
                'allocations' => (int)$allocations,
                'backups' => (int)$backups,
            ],
        ];

        $feature_limits = pteroSyncGetOption($params, 'feature_limits');
        $feature_limits = json_decode($feature_limits, true);
        if ($feature_limits) {
            $updateData['feature_limits'] = array_merge($updateData['feature_limits'], $feature_limits);
        }

        $updateResult = pteroSyncApplicationApi($params, 'servers/' . $serverId . '/build?include=allocations', $updateData, 'PATCH');
        if ($updateResult['status_code'] !== 200) throw new Exception('無法更新伺服器資源，錯誤代碼：' . $updateResult['status_code'] . '。原因請看模組紀錄（Module Log）。');
        $allocation = $updateResult['attributes']['allocation'];
        $serverAllocations = $updateResult['attributes']['relationships']['allocations']['data'];

        pteroSync_getServerIPAndPort($serverAllocations, $allocation);

        $nestId = pteroSyncGetOption($params, 'nest_id');
        $eggId = pteroSyncGetOption($params, 'egg_id');
        $eggData = pteroSyncApplicationApi($params, 'nests/' . $nestId . '/eggs/' . $eggId . '?include=variables');
        if ($eggData['status_code'] !== 200) throw new Exception('無法讀取 Egg 資料，錯誤代碼：' . $eggData['status_code'] . '。原因請看模組紀錄（Module Log）。');

        $default_variables = pteroSyncGetOption($params, 'default_variables');
        $default_variables = json_decode($default_variables, true);
        $environment = [];
        foreach ($eggData['attributes']['relationships']['variables']['data'] as $key => $val) {
            $attr = $val['attributes'];
            $var = $attr['env_variable'];
            $default = $attr['default_value'];
            $friendlyName = pteroSyncGetOption($params, $attr['name']);
            $envName = pteroSyncGetOption($params, $attr['env_variable']);

            if (isset($friendlyName)) {
                $environment[$var] = "" . $friendlyName . "";
            } elseif (isset($envName)) {
                $environment[$var] = "" . $envName . "";
            } elseif (isset($default_variables[$var]) && !in_array($default_variables[$var], PteroSyncInstance::get()->dynamic_variables)) {
                $environment[$var] = "" . $default_variables[$var] . "";
            } else {
                $environment[$var] = "" . $default . "";
            }
        }


        $image = pteroSyncGetOption($params, 'image', $eggData['attributes']['docker_image']);
        $startup = pteroSyncGetOption($params, 'startup', $eggData['attributes']['startup']);
        $updateData = [
            'environment' => $environment,
            'startup' => $startup,
            'egg' => (int)$eggId,
            'image' => $image,
            'skip_scripts' => false,
        ];
        $updateResult = pteroSyncApplicationApi($params, 'servers/' . $serverId . '/startup', $updateData, 'PATCH');
        if ($updateResult['status_code'] !== 200) throw new Exception('無法更新伺服器啟動設定，錯誤代碼：' . $updateResult['status_code'] . '。原因請看模組紀錄（Module Log）。');

        if ($eggId !== $serverData['egg']) {
            //TODO Option to re install the egg
            //TODO what if the egg id is not same ?
            //TOOD should we looking for new ports ?
            //TOOD what should we do ?
            //pteroSyncApplicationApi($params, 'servers/' . $serverId . '/reinstall', [], 'POST');
        }

        $_SERVER_ID = $serverData['uuid'];
        $customFieldId = pteroSyncGetCustomFieldId($params);

        pteroSync_updateServerDomain($params);
        pteroSyncUpdateCustomField($params, $customFieldId, $_SERVER_ID);
    } catch (Exception $err) {
        return $err->getMessage();
    }

    return 'success';
}

function pterosync_AdminCustomButtonArray()
{
    return [
        '綁定面板帳號' => 'LinkPanelAccount',
    ];
}

/**
 * 僅限後台使用：把伺服器擁有者的面板帳號綁定給 WHMCS 客戶。
 * 執行前，管理員必須先確認客戶確實是該面板帳號的本人。
 */
function pterosync_LinkPanelAccount(array $params)
{
    try {
        $clientId = (string)($params['clientsdetails']['client_id'] ?? $params['userid'] ?? '');
        if ($clientId === '') throw new Exception('找不到 WHMCS 客戶編號。');

        $serverData = pteroSyncGetServer($params, true);
        if (!$serverData) throw new Exception('找不到這個服務對應的面板伺服器。');

        $userResult = pteroSyncApplicationApi($params, 'users/' . $serverData['user']);
        if ($userResult['status_code'] !== 200) throw new Exception('無法讀取面板帳號，錯誤代碼：' . $userResult['status_code']);
        if (($userResult['attributes']['root_admin'] ?? true) !== false) throw new Exception('這是面板管理員帳號，不能綁定。');
        if (strtolower($userResult['attributes']['email']) !== strtolower($params['clientsdetails']['email'])) {
            throw new Exception('面板帳號與 WHMCS 客戶的 Email 不同，不能綁定。');
        }

        PteroSyncInstance::get()->updatePterodactylUserData($userResult, $params, ['external_id' => $clientId]);
    } catch (Exception $err) {
        return $err->getMessage();
    }

    return 'success';
}

function pterosync_LoginLink(array $params)
{
    if ($params['moduletype'] !== 'pterosync') return;
    try {
        $server = pteroSyncGetServer($params, true);
        if (!$server) return;

        $hostname = pteroSyncGetHostname($params);
        $button1 = '<a class="btn btn-info text-uppercase"  
                    href="' . $hostname . '/server/' . $server['identifier'] . '" target="_blank">
                 <i class="fas fa-eye fa-fw"></i>
                檢視伺服器
              </a>';
        $button2 = '<a class="btn btn-primary text-uppercase"  
                 href="' . $hostname . '/admin/servers/view/' . $server['id'] . '" 
                 target="_blank">
                 <i class="fas fa-sign-in fa-fw"></i>
                面板後台
                </a>';
        // JavaScript to add buttons and hide the existing button
        echo '<script>
            const link1 = `' . $button1 . '`;
            const link2 = `' . $button2 . '`;
          </script>';

        echo '<script>
            jQuery(document).ready(function($) {
                // Hide the existing button
                $("#btnLoginLinkTrigger").hide();
               
                var buttonGroup = $("#btnLoginLinkTrigger").parent(); // Assuming buttons are in the same group

                // Add new buttons
                $(buttonGroup).prepend(link1);
                $(buttonGroup).prepend(link2);

            });
          </script>';
        return $button2;
    } catch (Exception $err) {

    }
}

/**
 * 後台服務頁的面板資訊
 */
function pterosync_AdminServicesTabFields($params)
{
    $e = fn($value) => htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    try {
        $serverData = pteroSyncGetServer($params, true, 'user,allocations');
        if (!$serverData) return ['面板伺服器' => '面板上沒有這個服務的伺服器'];

        $hostname = pteroSyncGetHostname($params);
        $user = $serverData['relationships']['user']['attributes'] ?? [];
        $status = pteroSyncServerStatus($serverData);
        $statusText = [
            '' => '正常',
            'installing' => '安裝中',
            'install_failed' => '安裝失敗',
            'reinstall_failed' => '重新安裝失敗',
            'suspended' => '已停用',
            'restoring_backup' => '正在還原備份',
        ][$status] ?? $status;
        $account = [
            'linked' => '<span class="label label-success">已綁定</span> 客戶可以自己改面板密碼',
            'unlinked' => '<span class="label label-warning">未綁定</span> 客戶可在服務頁用 Email 驗證，或由你確認身分後按「綁定面板帳號」',
            'admin' => '<span class="label label-danger">面板管理員</span> 不能綁定，也不能從 WHMCS 改密碼',
        ][pteroSyncAccountState($params, $user)];

        pteroSync_getServerIPAndPort($serverData['relationships']['allocations']['data'] ?? [], $serverData['allocation']);
        $limits = $serverData['limits'];
        $link = fn($path, $text) => '<a href="' . $e($hostname . $path) . '" target="_blank" rel="noopener">' . $e($text) . '</a>';

        return [
            '面板伺服器' => $link('/admin/servers/view/' . (int)$serverData['id'], $serverData['name'] ?? $serverData['identifier']) . '（' . $e($statusText) . '）',
            '伺服器位址' => $e(PteroSyncInstance::get()->server_ip . ':' . PteroSyncInstance::get()->server_port),
            '面板資源' => $e('CPU ' . $limits['cpu'] . '%，記憶體 ' . $limits['memory'] . ' MB，磁碟 ' . $limits['disk'] . ' MB（0 為無上限）'),
            '面板帳號' => $link('/admin/users/view/' . (int)($user['id'] ?? 0), ($user['username'] ?? '') . '（' . ($user['email'] ?? '') . '）'),
            '帳號綁定' => $account,
        ];
    } catch (Throwable $err) {
        return ['面板伺服器' => $e($err->getMessage())];
    }
}


function pterosync_ClientArea(array $params)
{
    if ($params['moduletype'] !== 'pterosync') return;

    global $_LANG;

    try {
        $isAdmin = $_SESSION['adminid'] ?? 0;
        $hostname = pteroSyncGetHostname($params);
        $serverId = pteroSyncIsAddon($params) ? '' : ($params['customfields']['UUID (Server ID)'] ?? '');
        $serverStatusType = pteroSyncGetOption($params, 'hide_server_status');
        $allowServerConfigurationEdit = pteroSyncGetOption($params, 'allow_server_configuration_edit');
        $allowStartUpEdit = false;
        $allowSettingsEdit = false;

        if ($allowServerConfigurationEdit == 'both') {
            $allowStartUpEdit = true;
            $allowSettingsEdit = true;
        }

        if ($allowServerConfigurationEdit == 'startup' && PteroSyncInstance::get()->allow_startup_edit === true) {
            $allowStartUpEdit = true;
        }
        if ($allowServerConfigurationEdit == 'settings' && PteroSyncInstance::get()->allow_variables_edit === true) {
            $allowSettingsEdit = true;
        }
        //hide this for now ?
        $allowStartUpEdit = false;
        $params['allowSettingsEdit'] = $allowSettingsEdit;
        $params['allowStartUpEdit'] = $allowStartUpEdit;

        $serverData = pteroSyncGetServer($params, true, 'user,node,allocations,nest,egg');

        if (!$serverData) {
            return [
                'templatefile' => 'templates/error.tpl',
                'vars' => ['errorMessage' => $_LANG['SERVER_NOT_FOUND']]
            ];
        }

        $endpoint = 'servers/' . $serverData['identifier'] . '/resources';
        // 安裝中或已停用時，面板不提供即時狀態，這裡一律視為離線。
        $serverState = pteroSyncClientApi($params, $endpoint);
        $currentState = $serverState['attributes']['current_state'] ?? 'offline';
        $params['resourceUsage'] = pteroSyncResourceUsage($serverData, $serverState);
        if (isset($_GET['modop']) && $_GET['modop'] == 'custom' && isset($_GET['a'])) {


            if ($serverState['status_code'] === 404) {
                pteroSyncreturnJsonMessage($_LANG['SERVER_NOT_FOUND'], 404);
            }

            $action = match ($_GET['a']) {
                'startServer' => 'pteroSyncStartServer',
                'restartServer' => 'pteroSyncRestartServer',
                'stopServer' => 'pteroSyncStopServer',
                'killServer' => 'pteroSyncKillServer',
                'saveServerVariables' => 'pteroSyncSaveServerVariables',
                'saveServerStartup' => 'pteroSyncSaveServerStartup',
                'requestLinkCode' => 'pteroSyncRequestLinkCode',
                'confirmLinkCode' => 'pteroSyncConfirmLinkCode',
                'getState', 'getFtpDetails' => 'pteroSyncServerState',
                default => false,
            };

            if ($action !== false) {
                if ($action !== 'pteroSyncServerState') pteroSyncRequireCsrf();
                $action($params, $serverData, $currentState);
                exit(200);
            }

            pteroSyncreturnJsonMessage('ACTION_NOT_FOUND');
        }


        $showIp = pteroSyncShowsIp($params['configoption19'] ?? '');
        $showSftp = pteroSyncShowsSftp($params['configoption19'] ?? '');
        [$game, $address, $queryPort] = pteroSyncGenerateServerStatusArray($serverData, $showIp ? $serverStatusType : 'off');

        // Update server UUID if empty
        if ($serverId == '') {
            $serverId = $serverData['uuid'];
            $customFieldId = pteroSyncGetCustomFieldId($params);
            pteroSyncUpdateCustomField($params, $customFieldId, $serverData['uuid']);
        }

        // Update server IP if empty
        if ($params['domain'] == '' || !$showIp) {
            pteroSync_updateServerDomain($params);
        }

        // 一律使用面板目前的位址，避免顯示舊資料，或讓附加服務顯示成主服務的位址。
        // 不公開時連資料都不交給範本，網頁原始碼裡也不會出現。
        $serverIp = $showIp ? (PteroSyncInstance::get()->server_alias_ip ?: PteroSyncInstance::get()->server_ip) . ':' . PteroSyncInstance::get()->server_port : '';

        // 網址會放進 HTML 與 JavaScript，先移除可能跳脫字串的字元。
        $actionUrl = preg_replace('/[\'"<>\\\\`\s]/', '', "https://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]");
        $vars = [
            'moduleDir' => __DIR__,
            'serviceId' => $params['serviceid'],
            'currentState' => $currentState,
            'serverIp' => $serverIp,
            'serverId' => $serverId,
            'isAdmin' => $isAdmin,
            'allowStartUpEdit' => $allowStartUpEdit,
            'allowSettingsEdit' => $allowSettingsEdit
        ];


        $userAttributes = $serverData['relationships']['user']['attributes'];
        $nodeAttributes = $serverData['relationships']['node']['attributes'];
        $accountState = pteroSyncAccountState($params, $userAttributes);
        $overviewVars = [
            'panelUrl' => $hostname,
            'serverStatus' => pteroSyncServerStatus($serverData),
            'accountState' => $accountState,
            // 未確認本人前，不顯示既有面板帳號的使用者名稱。
            'panelUsername' => $accountState === 'linked' ? $userAttributes['username'] : '',
            'panelEmail' => $accountState === 'linked' ? $userAttributes['email'] : '',
            'canSelfLink' => pteroSyncCanSelfLink($params, $userAttributes),
            'clientEmail' => $params['clientsdetails']['email'] ?? '',
            'canChangePassword' => $accountState === 'linked' && PteroSyncInstance::get()->enable_client_area_password_changer === true,
            'showResourceUsage' => (bool)PteroSyncInstance::get()->show_resource_usage,
            'resourceUsageJson' => json_encode($params['resourceUsage']),
            'pteroToken' => pteroSyncCsrfToken(),
            'serviceUrl' => $hostname . '/server/' . $serverData['identifier'],
            'getStateUrl' => $actionUrl . '&modop=custom&a=getState',
            'startUrl' => $actionUrl . '&modop=custom&a=startServer',
            'rebootUrl' => $actionUrl . '&modop=custom&a=restartServer',
            'stopUrl' => $actionUrl . '&modop=custom&a=stopServer',
            'killUrl' => $actionUrl . '&modop=custom&a=killServer',
            'requestLinkUrl' => $actionUrl . '&modop=custom&a=requestLinkCode',
            'confirmLinkUrl' => $actionUrl . '&modop=custom&a=confirmLinkCode',
            'ftpDetails' => [
                'username' => $showSftp && $accountState === 'linked' ? $userAttributes['username'] . '.' . $serverData['identifier'] : '',
                'host' => $showSftp ? 'sftp://' . $nodeAttributes['fqdn'] . ':' . $nodeAttributes['daemon_sftp'] : ''
            ],
            'gameQueryData' => [
                'game' => $game,
                'address' => $address,
                'port' => $queryPort,
            ]
        ];

        $vars = array_merge($overviewVars, $vars);
        [$variables, $meta] = pteroSyncGetServerVariables($params, $serverData['uuid']);

        $environment = $serverData['container']['environment'];
        $editableVariables = [];
        if ($variables) {
            foreach ($variables as $variable) {
                $attr = $variable['attributes'];
                if ($attr['is_editable']) {

                    $pattern = '/(?<!<a href=")(https?:\/\/[^\s"]+)(?!")/i';
                    $replacement = '<a href="$1" target="_blank">$1</a>';
                    $attr['description'] = preg_replace($pattern, $replacement, $attr['description']);


                    $rules = $attr['rules'];
                    $arr = $attr;
                    $arr['options'] = [];
                    $arr['rule'] = 'input';
                    $arr['max_input'] = 255;

                    if (preg_match('/\bin:0,1\b/', $rules) && preg_match('/in:0,1/', $rules) && !preg_match('/in:0,1,/', $rules)) {
                        $arr['rule'] = 'switch';
                    }

                    if (str_contains($rules, 'numeric') && $arr['rule'] != 'switch') {
                        $arr['rule'] = 'number';
                    }

                    if (str_contains($rules, 'in:') && $arr['rule'] != 'switch') {
                        $arr['rule'] = 'select';
                        $explode = explode('in:', $rules);
                        if (isset($explode[1])) {
                            $arr['options'] = explode(',', $explode[1]);
                        }
                    }
                    if (str_contains($rules, 'max:')) {
                        $arr['max_input'] = str_replace('max:', '', $rules);
                    }


                    $arr['required'] = str_contains($rules, 'required');


                    $editableVariables[] = $arr;
                }
            }

        }
        $vars = array_merge([
            'editableVariables' => $editableVariables,
            'environment' => $environment,
            'saveSettingUrl' => $actionUrl . '&modop=custom&a=saveServerVariables',
            'saveStartupUrl' => $actionUrl . '&modop=custom&a=saveServerStartup',
        ], $vars);


        return [
            'templatefile' => 'clientarea.tpl',
            'vars' => $vars
        ];
    } catch (Exception $err) {
        logModuleCall('PteroSync-WHMCS', '客戶頁面錯誤', ['serviceid' => $params['serviceid']], $err->getMessage());
        if (isset($_GET['modop']) && $_GET['modop'] === 'custom') {
            pteroSyncreturnJsonMessage('PANEL_UNAVAILABLE', 502);
        }
        return [
            'templatefile' => 'templates/error.tpl',
            'vars' => ['errorMessage' => $_LANG['PANEL_UNAVAILABLE']]
        ];
    }
}
