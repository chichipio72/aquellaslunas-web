<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/site-configuration.php';
require_once __DIR__ . '/../includes/site-menu.php';

function missingMenuAssert(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
class MissingMenuPDO extends PDO
{
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $query = str_replace('ON DUPLICATE KEY UPDATE group_id=VALUES(group_id),sort_order=VALUES(sort_order),public_visible=VALUES(public_visible),admin_visible=VALUES(admin_visible)',
            'ON CONFLICT(section_id) DO UPDATE SET group_id=excluded.group_id,sort_order=excluded.sort_order,public_visible=excluded.public_visible,admin_visible=excluded.admin_visible', $query);
        return parent::prepare($query, $options);
    }
}
$db = new MissingMenuPDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$db->exec('CREATE TABLE site_menu_groups(id TEXT PRIMARY KEY,label TEXT,sort_order INTEGER);
CREATE TABLE site_menu_sections(section_id TEXT PRIMARY KEY,group_id TEXT,sort_order INTEGER,public_visible INTEGER,admin_visible INTEGER)');
$cache = &astronomySiteConfigRuntimeCache();$cache['loaded']=true;$cache['values']=astronomySiteConfigDefaults();
$groups=astronomySiteMenuDefaultGroups();$sections=astronomySiteMenuDefaultAssignments();
$insert=$db->prepare('INSERT INTO site_menu_groups VALUES(:id,:label,:sort_order)');foreach($groups as $group)$insert->execute($group);
$insert=$db->prepare('INSERT INTO site_menu_sections VALUES(:section_id,:group_id,:sort_order,:public_visible,:admin_visible)');
foreach($sections as $id=>$row) if($id!=='android_app') $insert->execute(['section_id'=>$id]+array_map(static fn($value)=>is_bool($value)?(int)$value:$value,$row));
$sections['android_app']=['group_id'=>'about','sort_order'=>5,'public_visible'=>true,'admin_visible'=>true];
astronomySiteMenuUpdate($db,$groups,$sections);
$stored=$db->query("SELECT group_id,sort_order,public_visible,admin_visible FROM site_menu_sections WHERE section_id='android_app'")->fetch();
missingMenuAssert($stored===['group_id'=>'about','sort_order'=>5,'public_visible'=>1,'admin_visible'=>1], 'Saving a catalog section absent from the database silently lost the submitted values.');
astronomySiteMenuUpdate($db,$groups,$sections);
missingMenuAssert((int)$db->query('SELECT COUNT(*) FROM site_menu_sections')->fetchColumn()===count($sections),'Repeated saving duplicated or lost menu entries.');
$sections['notifications']['public_visible']=false;
astronomySiteMenuUpdate($db,$groups,$sections);
missingMenuAssert((int)$db->query("SELECT public_visible FROM site_menu_sections WHERE section_id='notifications'")->fetchColumn()===0,'Saving an existing section stopped working.');
$snapshot=$db->query('SELECT * FROM site_menu_sections ORDER BY section_id')->fetchAll();
$invalid=$sections;$invalid['invented']=$sections['android_app'];$rejected=false;
try { astronomySiteMenuUpdate($db,$groups,$invalid); } catch(InvalidArgumentException){$rejected=true;}
missingMenuAssert($rejected && $db->query('SELECT * FROM site_menu_sections ORDER BY section_id')->fetchAll()===$snapshot,'Unknown sections were accepted or changed data.');
$db->exec("CREATE TRIGGER reject_test_order BEFORE UPDATE ON site_menu_sections WHEN NEW.section_id='android_app' AND NEW.sort_order=99 BEGIN SELECT RAISE(ABORT,'synthetic failure'); END");
$changedGroups=$groups;$changedGroups['about']['label']='Must roll back';$changed=$sections;$changed['android_app']['sort_order']=99;$failed=false;
try { astronomySiteMenuUpdate($db,$changedGroups,$changed); } catch(PDOException){$failed=true;}
missingMenuAssert($failed && !$db->inTransaction(),'Failed save did not roll back.');
missingMenuAssert($db->query("SELECT label FROM site_menu_groups WHERE id='about'")->fetchColumn()===$groups['about']['label'],'A failed save left group changes committed.');
missingMenuAssert($db->query('SELECT * FROM site_menu_sections ORDER BY section_id')->fetchAll()===$snapshot,'A failed save left partial section changes.');
echo "OK missing menu sections: initial insert, selected group/order/visibility, repeat saves, existing entries, catalog validation and atomic rollback (isolated SQLite)\n";
