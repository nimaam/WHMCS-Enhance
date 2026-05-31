<?php

namespace EnhanceAddon;

require_once __DIR__ . '/../../../servers/enhance/api/vendor/autoload.php';

use OpenAPI\Client\Configuration;
use OpenAPI\Client\Api\ServersApi;
use OpenAPI\Client\Api\WebsitesApi;
use OpenAPI\Client\Api\PlansApi;
use OpenAPI\Client\Api\MembersApi;
use OpenAPI\Client\Api\CustomersApi;
use OpenAPI\Client\Api\MysqlApi;
use OpenAPI\Client\Api\EmailsApi;
use OpenAPI\Client\Api\SubscriptionsApi;
use GuzzleHttp\Client;

class DashboardData
{
    private $api;
    private $moOrgId;
    private $panelHostname;
    private $serverName;
    private $servers = null;
    private $groups = null;

    public function __construct($apiClients, $moOrgId, $panelHostname, $serverName)
    {
        $this->api = (object) $apiClients;
        $this->moOrgId = $moOrgId;
        $this->panelHostname = $panelHostname;
        $this->serverName = $serverName;
    }

    public static function fromServerConfig($row)
    {
        $hostname = $row->hostname;
        $moOrgId = $row->username;

        $accessHash = '';
        if (!empty($row->password)) {
            $accessHash = function_exists('decrypt') ? decrypt($row->password) : $row->password;
        }
        if (empty($accessHash) && !empty($row->accesshash)) {
            $accessHash = function_exists('decrypt') ? decrypt($row->accesshash) : $row->accesshash;
        }

        $config = Configuration::getDefaultConfiguration()
            ->setAccessToken($accessHash)
            ->setHost("https://{$hostname}/api");

        $client = new Client();

        return new self([
            'servers' => new ServersApi($client, $config),
            'websites' => new WebsitesApi($client, $config),
            'plans' => new PlansApi($client, $config),
            'members' => new MembersApi($client, $config),
            'customers' => new CustomersApi($client, $config),
            'mysql' => new MysqlApi($client, $config),
            'emails' => new EmailsApi($client, $config),
            'subscriptions' => new SubscriptionsApi($client, $config),
        ], $moOrgId, $hostname, $row->name);
    }

    private function getServers()
    {
        if ($this->servers === null) {
            $listing = $this->api->servers->getServers();
            $this->servers = $listing->getItems();
        }
        return $this->servers;
    }

    private function getServerGroups()
    {
        if ($this->groups === null) {
            $listing = $this->api->servers->getServerGroups();
            $this->groups = $listing->getItems();
        }
        return $this->groups;
    }

    private function getFirstIp($server)
    {
        try {
            $ips = $server->getIps();
            if (!empty($ips)) {
                foreach ($ips as $ip) {
                    if ($ip->getIsPrimary()) {
                        return $ip->getIp();
                    }
                }
                return $ips[0]->getIp();
            }
        } catch (\Exception $e) {
        }
        return 'N/A';
    }

    private function getClusterNameForGroup($groupId)
    {
        return $this->serverName;
    }

    private function getGroupName($groupId)
    {
        if (!$groupId) {
            return 'Default';
        }
        $groups = $this->getServerGroups();
        foreach ($groups as $g) {
            if ($g->getId() === $groupId) {
                return $g->getName();
            }
        }
        return 'Default';
    }

    public function getClusters()
    {
        $allServers = $this->getServers();

        $clusters = [];
        foreach ($allServers as $s) {
            if ($s->getIsControlPanel()) {
                $clusters[] = [
                    'cluster_name' => $this->serverName,
                    'master_name' => $s->getFriendlyName(),
                    'master_domain' => $this->panelHostname,
                    'master_ip' => $this->getFirstIp($s),
                ];
            }
        }

        return $clusters;
    }

    public function getGroups()
    {
        $allServers = $this->getServers();
        $groups = $this->getServerGroups();

        $serversPerGroup = [];
        foreach ($allServers as $s) {
            $gid = $s->getGroupId();
            if (!isset($serversPerGroup[$gid])) {
                $serversPerGroup[$gid] = 0;
            }
            $serversPerGroup[$gid]++;
        }

        $result = [];
        foreach ($groups as $g) {
            $gid = $g->getId();
            $result[] = [
                'cluster' => $this->getClusterNameForGroup($gid),
                'group_name' => $g->getName(),
                'group_id' => $gid,
                'num_servers' => $serversPerGroup[$gid] ?? 0,
                'num_hosts' => $serversPerGroup[$gid] ?? 0,
            ];
        }

        return $result;
    }

    public function getAppServers()
    {
        $allServers = $this->getServers();

        $websites = [];
        try {
            $listing = $this->api->websites->getWebsites($this->moOrgId, null, 10000, null, null, null, true);
            $websites = $listing->getItems();
        } catch (\Exception $e) {
        }

        $websitesPerServer = [];
        foreach ($websites as $w) {
            try {
                $sid = $w->getAppServerId();
                if ($sid) {
                    if (!isset($websitesPerServer[$sid])) {
                        $websitesPerServer[$sid] = 0;
                    }
                    $websitesPerServer[$sid]++;
                }
            } catch (\Exception $e) {
            }
        }

        $result = [];
        foreach ($allServers as $s) {
            try {
                $roles = $s->getRoles();
                if ($roles && $roles->getApplication() === 'enabled') {
                    $result[] = [
                        'cluster' => $this->getClusterNameForGroup($s->getGroupId()),
                        'group' => $this->getGroupName($s->getGroupId()),
                        'node_name' => $s->getFriendlyName(),
                        'node_ip' => $this->getFirstIp($s),
                        'num_accounts' => $websitesPerServer[$s->getId()] ?? 0,
                    ];
                }
            } catch (\Exception $e) {
            }
        }

        return $result;
    }

    public function getDbServers()
    {
        $allServers = $this->getServers();

        $orgs = [];
        try {
            $listing = $this->api->customers->getOrgCustomers($this->moOrgId, null, null, null, null, true);
            $orgs = $listing->getItems();
        } catch (\Exception $e) {
        }

        $dbsPerServer = [];
        foreach ($orgs as $org) {
            try {
                $dbListing = $this->api->mysql->getOrgMySQLDBs($org->getId());
                $dbs = $dbListing->getItems();
                foreach ($dbs as $db) {
                    try {
                        $sid = $db->getServerId();
                        if ($sid) {
                            if (!isset($dbsPerServer[$sid])) {
                                $dbsPerServer[$sid] = 0;
                            }
                            $dbsPerServer[$sid]++;
                        }
                    } catch (\Exception $e) {
                    }
                }
            } catch (\Exception $e) {
            }
        }

        $result = [];
        foreach ($allServers as $s) {
            try {
                $roles = $s->getRoles();
                if ($roles && $roles->getDatabase() === 'enabled') {
                    $result[] = [
                        'cluster' => $this->getClusterNameForGroup($s->getGroupId()),
                        'group' => $this->getGroupName($s->getGroupId()),
                        'node_name' => $s->getFriendlyName(),
                        'node_ip' => $this->getFirstIp($s),
                        'num_databases' => $dbsPerServer[$s->getId()] ?? 0,
                    ];
                }
            } catch (\Exception $e) {
            }
        }

        return $result;
    }

    public function getEmailServers()
    {
        $allServers = $this->getServers();

        $allEmails = [];
        try {
            $listing = $this->api->emails->getEmails($this->moOrgId, null, null, null, null, null, true);
            $allEmails = $listing->getItems();
        } catch (\Exception $e) {
        }

        $allWebsites = [];
        try {
            $listing = $this->api->websites->getWebsites($this->moOrgId, null, 10000, null, null, null, true);
            $allWebsites = $listing->getItems();
        } catch (\Exception $e) {
        }

        $websiteEmailServer = [];
        foreach ($allWebsites as $w) {
            try {
                $websiteEmailServer[$w->getId()] = $w->getEmailServerId();
            } catch (\Exception $e) {
            }
        }

        $emailsPerServer = [];
        $domainsPerServer = [];
        foreach ($allEmails as $email) {
            try {
                $wid = $email->getWebsiteId();
                if ($wid && isset($websiteEmailServer[$wid])) {
                    $sid = $websiteEmailServer[$wid];
                    if (!isset($emailsPerServer[$sid])) {
                        $emailsPerServer[$sid] = 0;
                    }
                    $emailsPerServer[$sid]++;

                    if (!isset($domainsPerServer[$sid])) {
                        $domainsPerServer[$sid] = [];
                    }
                    $domain = $email->getAddress();
                    if ($domain) {
                        $parts = explode('@', $domain);
                        if (count($parts) === 2) {
                            $domainsPerServer[$sid][$parts[1]] = true;
                        }
                    }
                }
            } catch (\Exception $e) {
            }
        }

        $result = [];
        foreach ($allServers as $s) {
            try {
                $roles = $s->getRoles();
                if ($roles && $roles->getEmail() === 'enabled') {
                    $sid = $s->getId();
                    $result[] = [
                        'cluster' => $this->getClusterNameForGroup($s->getGroupId()),
                        'group' => $this->getGroupName($s->getGroupId()),
                        'node_name' => $s->getFriendlyName(),
                        'node_ip' => $this->getFirstIp($s),
                        'num_domains' => isset($domainsPerServer[$sid]) ? count($domainsPerServer[$sid]) : 0,
                        'num_mail_accounts' => $emailsPerServer[$sid] ?? 0,
                    ];
                }
            } catch (\Exception $e) {
            }
        }

        return $result;
    }

    public function getBackupServers()
    {
        $allServers = $this->getServers();

        $result = [];
        foreach ($allServers as $s) {
            try {
                $roles = $s->getRoles();
                if ($roles && $roles->getBackup() === 'enabled') {
                    $result[] = [
                        'cluster' => $this->getClusterNameForGroup($s->getGroupId()),
                        'group' => $this->getGroupName($s->getGroupId()),
                        'node_name' => $s->getFriendlyName(),
                        'node_ip' => $this->getFirstIp($s),
                    ];
                }
            } catch (\Exception $e) {
            }
        }

        return $result;
    }

    public function getPackages()
    {
        $url = "https://{$this->panelHostname}/api/orgs/{$this->moOrgId}/plans";
        $token = $this->api->plans->getConfig()->getAccessToken();

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ["Authorization: Bearer {$token}"],
            CURLOPT_TIMEOUT => 30,
        ]);
        $body = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200) {
            throw new \RuntimeException("HTTP {$httpCode}: {$body}");
        }

        $data = json_decode($body, true);
        $plans = $data['items'] ?? [];

        $result = [];
        foreach ($plans as $p) {
            $customers = 0;
            foreach ($p['resources'] ?? [] as $r) {
                if ($r['name'] === 'customers') {
                    $customers = $r['total'] ?? 0;
                    break;
                }
            }

            $cg = $p['cgroupLimits'] ?? [];

            $result[] = [
                'id' => $p['id'],
                'name' => $p['name'],
                'subscribers' => $p['subscriptionsCount'] ?? 0,
                'customers' => $customers,
                'nproc' => $cg['nproc'] ?? -1,
                'memoryLimit' => $cg['memoryLimit'] ?? -1,
                'iops' => $cg['iops'] ?? -1,
                'ioBandwidth' => $cg['ioBandwidth'] ?? -1,
                'virtualCpus' => $cg['virtualCpus'] ?? -1,
                'swapLimit' => $cg['swapLimit'] ?? -1,
                'defaultPhpVersion' => $p['defaultPhpVersion'] ?? '',
                'redisAllowed' => $p['redisAllowed'] ?? false,
            ];
        }

        return $result;
    }

    public function getSsoUrl()
    {
        $members = $this->api->members->getMembers($this->moOrgId)->getItems();
        foreach ($members as $m) {
            $memberRoles = $m->getRoles();
            if (is_array($memberRoles) && in_array('Owner', $memberRoles)) {
                try {
                    $raw = $this->api->members->getOrgMemberLogin($this->moOrgId, $m->getId());
                    return trim((string)$raw, '"');
                } catch (\Exception $e) {
                    return 'https://' . $this->panelHostname;
                }
            }
        }
        return 'https://' . $this->panelHostname;
    }
}
