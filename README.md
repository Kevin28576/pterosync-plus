# PteroSync 繁體中文版

WHMCS 與 [Pterodactyl](https://pterodactyl.io/) 遊戲面板的串接模組。客戶下單後自動建立伺服器，並依帳單狀態停用、恢復或刪除。

本專案改作自 [wohahobg/pterosync](https://github.com/wohahobg/pterosync)，將後台、客戶頁面與錯誤訊息翻譯成臺灣繁體中文，並調整了面板帳號與密碼的處理方式。這不是原作者發布的官方版本。

> **測試狀態：** 已在 PHP 8.4 搭配模擬的 WHMCS 與面板環境測試主要流程，尚未在正式的 WHMCS 與面板上驗證。上線前請先完成下方的[測試清單](#上線前測試清單)。

## 功能

- 自動建立、停用、恢復、刪除伺服器，以及變更方案
- 客戶可在客戶中心開機、重新啟動、關機，並查看 IP 與 SFTP 資訊
- 客戶可在客戶中心設定或修改面板密碼
- 支援以附加服務（Product Addon）加購獨立的伺服器
- 自動從指定範圍分配連接埠，支援獨立 IP 與固定連接埠
- 後台、客戶頁面、錯誤訊息與模組紀錄皆為繁體中文，客戶頁面另有英文

## 與原版的差異

| 項目 | 原版 | 本版 |
|---|---|---|
| 介面語言 | 後台為英文，繁中翻譯不完整 | 全面繁體中文，保留英文客戶頁面 |
| 預設語言 | 沒切換過語言的客戶看到英文 | 使用 WHMCS 的系統預設語言 |
| 記憶體單位 | 預設 MB | 預設 GB，可在 `config.json` 調整 |
| 面板已有相同 Email 的帳號 | 自動綁定 | 照常開通，但由管理員確認後才綁定 |
| 修改面板密碼 | 沒有額外檢查 | 只限已綁定的帳號、至少 8 個字元，且不能修改面板管理員 |
| 後台按鈕 | 無 | 新增「綁定面板帳號」 |
| 紀錄檔 | 可能可從網址讀取 | 以 `log/.htaccess` 禁止讀取 |

其他語言檔已移除，不支援的語言會顯示英文。

本版以原專案 2025-02-13 的版本為基礎，並自行加入附加服務（Product Addon）支援。

## 需求

- WHMCS，PHP 8.0 以上並啟用 cURL
- Pterodactyl 面板，WHMCS 主機要能連到面板網址
- 面板的 Application API 金鑰，以及面板管理員帳號的 Client API 金鑰

## 安裝

1. 下載本專案，把 `pterosync` 資料夾上傳到 WHMCS 的 `modules/servers/`，完成後的路徑是：

   ```text
   modules/servers/pterosync/pterosync.php
   ```

   資料夾名稱必須是 `pterosync`，不可更改。

2. 依需求修改 `config.json`，見[設定檔](#設定檔)。

3. 在 WHMCS 後台的 **System Settings → Servers** 新增伺服器：

   | 欄位 | 填入內容 |
   |---|---|
   | Module | Ptero Sync |
   | Hostname | 面板網域，不含 `https://` |
   | Password | Application API 金鑰 |
   | Access Hash | 面板管理員帳號的 Client API 金鑰，用於讀取狀態與開關機 |
   | Secure | 面板使用 HTTPS 時勾選 |

4. 按 **Test Connection** 確認連線，再建立伺服器群組並加入這台伺服器。

5. 編輯商品，在 **Module Settings** 選擇 Ptero Sync 與伺服器群組，填入資源與執行環境。

Application API 金鑰需要的權限：Users、Servers 為讀寫；Nodes、Allocations、Locations、Nests、Eggs 為讀取。

> API 金鑰等同面板的管理權限，請只填在 WHMCS 後台，不要寫進程式碼、截圖或 Issue。

## 設定檔

`pterosync/config.json`：

| 設定 | 預設值 | 說明 |
|---|---|---|
| `game_panel` | `pterodactyl` | 面板類型 |
| `memory_as_gb` | `true` | 商品的記憶體以 GB 計算，`false` 為 MB |
| `disk_as_gb` | `true` | 商品的磁碟空間以 GB 計算，`false` 為 MB |
| `swap_as_gb` | `false` | 商品的 Swap 以 GB 計算，`false` 為 MB |
| `show_server_information` | `false` | 在客戶頁面顯示遊戲狀態與玩家人數，會向第三方服務 `api.gamecms.org` 查詢 |
| `enable_client_area_password_changer` | `true` | 允許客戶在客戶中心修改面板密碼 |
| `enable_whmcs_user_sync` | `false` | 同步 WHMCS 的客戶資料與密碼到面板，本版未驗證，建議維持關閉 |
| `use_alias_ip` | `false` | 顯示面板設定的 IP 別名 |
| `allow_startup_edit` | `false` | 允許客戶修改啟動參數，目前程式未開放此功能 |
| `allow_variables_edit` | `false` | 允許客戶修改伺服器變數，需搭配商品設定 |

已經有商品時，改變單位會影響原本填寫的數值，請一併檢查所有商品。

## 面板帳號與密碼

| 情況 | 開通 | 客戶自行修改密碼 |
|---|---|---|
| 新客戶 | 自動建立面板帳號並綁定 | 可以 |
| 面板已有相同 Email 的帳號 | 自動開通，伺服器放進該帳號 | 管理員綁定後可以 |
| 面板管理員帳號 | 自動開通 | 不可以 |

Email 相同不代表是本人，所以既有的面板帳號需要人工綁定一次：

1. 寄信到該 Email 並請對方回覆，確認是帳號本人。
2. 在 WHMCS 後台開啟該客戶的服務頁。
3. 按「**綁定面板帳號**」。

綁定後，同一位客戶的其他服務也能使用修改密碼的功能。

## 附加服務

客戶可以在主商品底下加購另一台伺服器。在 WHMCS 的 **Product Addons** 編輯加購項目，於 **Module Settings** 選擇 Ptero Sync，再填入該伺服器的資源與執行環境即可。

- 面板上的 External ID：主服務為 `服務編號`，附加服務為 `服務編號.附加服務編號`，例如 `5286` 與 `5286.3`。編號格式與原專案相同。
- 停用、恢復、變更方案與刪除，只會動到各自的伺服器。
- 主服務與附加服務使用同一個面板帳號，修改密碼會同時影響兩者。
- 不需要開伺服器的加購項目，例如備份或客服，請勿選擇這個模組。

## 上線前測試清單

- [ ] 新客戶下單後自動建立伺服器，CPU、記憶體、磁碟空間正確
- [ ] 新客戶可以在客戶中心設定密碼，並登入面板與 SFTP
- [ ] 含有 `&`、`<`、`"` 等符號的密碼可以正常登入
- [ ] 使用面板既有的 Email 下單時可以開通，綁定前不能修改密碼
- [ ] 按「綁定面板帳號」後可以修改密碼
- [ ] 面板管理員的密碼無法從客戶中心修改
- [ ] 開機、重新啟動、關機正常
- [ ] 停用、恢復、變更方案、刪除正常
- [ ] 加購附加服務後建立第二台伺服器，資源與執行環境使用附加服務自己的設定
- [ ] 附加服務的客戶頁面顯示自己的 IP，且開關機只影響該伺服器
- [ ] 停用、刪除附加服務時，主服務的伺服器不受影響

## 疑難排解

- **連線測試失敗：** 確認網址、Secure 選項與 Application API 金鑰權限。
- **伺服器已建立，但客戶頁面讀不到狀態：** 確認 Access Hash 填的是面板管理員帳號的 Client API 金鑰。
- **記憶體大小不對：** 檢查 `config.json` 的 `memory_as_gb` 與商品填寫的數值。
- **需要詳細錯誤：** 在 WHMCS 後台開啟 Module Log 後重試。紀錄可能含有客戶資料，查完請關閉，分享前先遮蔽。

連接埠範圍與預設變數的進階用法，可參考[原專案的 Wiki](https://github.com/wohahobg/pterosync/wiki)（英文）。

## 授權

本專案採用 [MIT 授權](LICENSE)，並保留原始版權聲明。

- 原始版權：Stepan Fedotov
- PteroSync 作者：[Wohaho](https://github.com/wohahobg/pterosync)
- 繁體中文版維護：[Kevin28576](https://github.com/Kevin28576)

WHMCS 與 Pterodactyl 為各自擁有者的商標，本專案與其沒有隸屬關係。
