<?php
declare(strict_types=1);
require '/home/uptep/private/app/bootstrap.php';
require '/home/uptep/private/app/view.php';
require '/home/uptep/private/app/chaine.php';
require '/home/uptep/private/app/chaine-focus.php';
require '/home/uptep/private/app/map-view.php';
$u=requireUser();$canEdit=(bool)$u['is_chaine'];$error='';$unavailable=false;$drafts=[];
$success=$_SESSION['chaine_saved']??false;unset($_SESSION['chaine_saved']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!$canEdit) {http_response_code(403);$error='Le droit chaine est nécessaire pour modifier ce tableau.';}
    elseif (!validCsrf()) {http_response_code(403);$error='Le formulaire a expiré. Recharge la page avant de réessayer.';}
    elseif(post('action')==='delete_departed') {
        try {
            $id=filter_var(post('player_id'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            $version=filter_var(post('version'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if($id===false || $version===false)throw new DomainException('Ligne invalide.',422);
            deleteDepartedChaine($u,$id,$version);
            $_SESSION['chaine_saved']='deleted';redirect('/chaine.php');
        } catch(DomainException $ex){http_response_code($ex->getCode());$error=$ex->getMessage();}
        catch(Throwable $ex){error_log('UPTEP chaine delete: '.$ex->getMessage());http_response_code(503);$error='Suppression impossible pour le moment. Réessaie dans quelques instants.';}
    }
    else {
        $submitted=is_array($_POST['rows']??null)?$_POST['rows']:null;$changes=$submitted===null?null:chaineChanges($submitted);
        if($submitted!==null)$drafts=chaineDrafts($submitted);
        if ($changes===null) {http_response_code(422);$error='Choisis un grade et un ordre entier entre 1 et 999 999, ou laisse l’ordre vide. Rien n’a été enregistré.';}
        else try {
            $_SESSION['chaine_saved']=saveChaineRows($u,$changes);redirect('/chaine.php');
        } catch(DomainException $ex) {http_response_code($ex->getCode());$error=$ex->getMessage();}
        catch(Throwable $ex) {error_log('UPTEP chaine save: '.$ex->getMessage());http_response_code(503);$error='Enregistrement interrompu. Les lignes encore signalées comme modifiées ne sont pas enregistrées : réessaie dans quelques instants.';}
    }
}
$players=[];$departed=[];$latest='';$movements=[];$focus=['self'=>null,'targets'=>[],'reason'=>'unlinked'];
try {
    $players=chainePlayers();
    $q=db()->prepare('SELECT player_id,pseudo,grade,sort_order,version FROM chaine_members WHERE server=?');$q->execute([CHAINE_SERVER]);$assignments=[];
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row)$assignments[(string)$row['player_id']]=$row;
    $present=array_fill_keys(array_map(static fn($p)=>(string)$p['player_id'],$players),true);
    foreach($assignments as $id=>$saved)if(!isset($present[$id]))$departed[]=$saved;
    usort($departed,static fn($a,$b)=>strnatcasecmp($a['pseudo']??'', $b['pseudo']??''));
    foreach($players as &$player) {
        $saved=$assignments[(string)$player['player_id']]??[];
        $player['chaine_grade']=$saved['grade']??null;$player['sort_order']=$saved['sort_order']??null;$player['version']=$saved['version']??0;
        if($player['export_version']>$latest)$latest=$player['export_version'];
    } unset($player);
    $movements=chaineMovements($players);
    $focus=chaineFocus($players,$u['game_player_id']===null?null:(int)$u['game_player_id']);
    usort($players,static function(array $a,array $b):int {
        $ga=array_search($a['chaine_grade'],CHAINE_GRADES,true);$gb=array_search($b['chaine_grade'],CHAINE_GRADES,true);
        return (($ga===false?99:$ga)<=>($gb===false?99:$gb)) ?: chaineOrderCompare($a,$b) ?: strnatcasecmp($a['pseudo'],$b['pseudo']) ?: ((int)$a['player_id']<=>(int)$b['player_id']);
    });
} catch(Throwable $ex) {error_log('UPTEP chaine read: '.$ex->getMessage());http_response_code(503);$unavailable=true;}
$groups=['main'=>[], 'outside'=>[]];
foreach($players as $player)$groups[$player['chaine_grade']==='Hors chaîne'?'outside':'main'][]=$player;
workspaceStart($u,'chaine');
?>
<div class="chaine-page"><h1>chaine</h1><p class="admin-intro">Les membres UPTEP et leur place dans la chaîne.</p>
<?php if($error): ?><div class="form-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if($success==='deleted'): ?><div class="admin-success" role="status">Le membre a été supprimé de la base chaîne.</div>
<?php elseif(is_array($success)): ?>
<?php if($success['saved']>0 || !$success['rejected']): ?><div class="admin-success" role="status"><?= $success['saved']===0?'Aucune modification à enregistrer.':($success['saved']===1?'1 modification enregistrée.':$success['saved'].' modifications enregistrées.') ?></div><?php endif; ?>
<?php if($success['rejected']): ?><div class="form-error" role="alert">Non enregistré (ligne modifiée entre-temps ou joueur absent du dernier relevé) : <?= e(implode(', ',$success['rejected'])) ?>. Vérifie les valeurs actualisées avant de réessayer.</div><?php endif; ?>
<?php endif; ?>
<?php if($unavailable): ?><div class="form-error" role="alert">Les dernières informations du jeu sont momentanément indisponibles. Réessaie dans quelques instants.</div>
<?php else: ?>
<div class="chaine-personal-note">
<?php if($focus['reason']==='unlinked'): ?><a href="/compte.php">Renseigne ton ID en jeu dans Mon compte</a> pour afficher ta position et les cibles à portée.
<?php elseif($focus['reason']==='absent'): ?>Ton joueur n’apparaît pas dans le relevé UPTEP actuel. <a href="/compte.php">Vérifier mon ID</a>.
<?php else: ?><span class="personal-key key-self">Votre position</span><span class="personal-key key-target">Cibles à portée sous vous : <?= count($focus['targets']) ?></span><?php if($focus['reason']==='unranked'): ?> Un grade Grenier, Passeur ou Chasseur est nécessaire pour calculer tes cibles.<?php elseif($focus['reason']==='unavailable'): ?> Cibles indisponibles avec ton état actuel.<?php endif; ?>
<?php endif; ?></div>
<?php
// Plan de chasses (lecture seule, paramètres GET) : fourmis et chasses disponibles du viewer.
$planArmy=filter_var($_GET['fourmis']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000000000000]]);
$planSlots=filter_var($_GET['chasses']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>100]]);
$plan=($planArmy!==false&&$planSlots!==false)?chaineFloodPlan($players,$u['game_player_id']===null?null:(int)$u['game_player_id'],$planArmy,$planSlots,$movements):null;
?>
<?php if($focus['reason']==='ready'): ?>
<section class="users-panel chaine-plan-panel" aria-labelledby="chaine-plan-title">
<div class="users-panel-heading"><h2 id="chaine-plan-title">Cibles de flood prioritaires</h2></div>
<form method="get" action="/chaine.php" class="chaine-plan-form" autocomplete="off">
<label>Fourmis disponibles <input type="number" name="fourmis" min="1" max="1000000000000" step="1" required value="<?= $planArmy===false?'':(int)$planArmy ?>"></label>
<label>Chasses disponibles <input type="number" name="chasses" min="1" max="100" step="1" required value="<?= $planSlots===false?'':(int)$planSlots ?>"></label>
<button class="save-user" type="submit">Calculer</button>
</form>
<?php if($plan!==null&&$plan['reason']==='ready'): ?>
<?php if(!$plan['targets']): ?><p class="chaine-empty">Aucune cible à portée avec ces moyens.</p><?php else: ?>
<p class="users-help">Une chasse rapporte 1 cm² par fourmi, plafonnée à 20 % du terrain de chasse courant de la cible. « À l’arrivée » vérifie, au temps de trajet estimé, que la cible est toujours dans ta portée 50 %–300 % (terrain des deux côtés incluant les chasses déclarées arrivant avant) : sinon le flood n’atteindra rien. Les joueurs marqués ↓ sont à descendre dans la chaîne (terrain trop haut pour leur place) : ils sont prioritaires.</p>
<div class="users-scroll" role="region" aria-label="Plan de chasses" tabindex="0"><table class="users-table"><thead><tr><th scope="col">Cible</th><th scope="col">TDC</th><th scope="col">Trajet</th><th scope="col">À l’arrivée</th><th scope="col">Chasses</th><th scope="col">Fourmis par chasse</th><th scope="col">Gain estimé</th></tr></thead><tbody>
<?php foreach($plan['targets'] as $t): ?>
<tr<?php if($t['arrival_ok']===false): ?> class="is-unreachable"<?php endif; ?>><th scope="row"><span class="user-display-name"><?= e($t['pseudo']) ?><?php if($t['down']): ?> <span class="chain-move chain-move-down" role="img" aria-label="À descendre dans la chaîne" title="À descendre dans la chaîne"><span aria-hidden="true">↓</span></span><?php endif; ?></span></th>
<td class="chaine-field"><?= number_format($t['field'],0,',',' ') ?></td>
<td><?= $t['travel_seconds']===null?'—':e(trajetsDuration($t['travel_seconds'])) ?></td>
<td><?php if($t['arrival_ok']===null): ?>inconnu<?php elseif($t['arrival_ok']): ?>✓ touchée<?php else: ?><strong>⚠ hors portée à l’arrivée</strong><?php endif; ?></td>
<td><?= count($t['hunts']) ?></td>
<td><?= e(implode(' + ',array_map(static fn($n)=>number_format($n,0,',',' '),$t['hunts']))) ?></td>
<td><?= number_format($t['gain'],0,',',' ') ?> cm² (<?= number_format($t['gain']*100/$t['field'],1,',',' ') ?> %)</td></tr>
<?php endforeach; ?></tbody></table></div>
<p class="users-help">Fourmis restantes : <?= number_format($plan['army_left'],0,',',' ') ?> · chasses restantes : <?= (int)$plan['slots_left'] ?> · ton TDC projeté : <?= number_format($plan['own']+array_sum(array_map(static fn($t)=>$t['gain'],$plan['targets'])),0,',',' ') ?> cm².</p>
<?php endif; ?><?php endif; ?>
</section>
<?php endif; ?>
<?php ob_start(); ?><?php // Alliance map: one point per member at its in-game coordinates, filtered in the browser.
// Attack speed (UPTEP+ research, latest active account per player) is chef-only, as on the HC dashboard.
$mapTimes=!empty($u['is_chef']);$speeds=[];
if($mapTimes)try{
    $q=db()->query("SELECT DISTINCT ON (u.game_player_id) u.game_player_id,s.data->'research'->>'vitesse_attaque' AS speed FROM user_stats s JOIN users u ON u.id=s.user_id WHERE u.status='active' AND u.game_player_id IS NOT NULL ORDER BY u.game_player_id,s.updated_at DESC");
    foreach($q->fetchAll(PDO::FETCH_ASSOC) as $row)if(is_string($row['speed'])&&preg_match('/\A[0-9]{1,3}\z/',$row['speed']))$speeds[(string)$row['game_player_id']]=(int)$row['speed'];
}catch(Throwable $ex){error_log('UPTEP chaine map speeds: '.$ex->getMessage());$mapTimes=false;}
$mapPlayers=[];
foreach($players as $player){
    if($player['x']===null||$player['y']===null)continue;
    $mapPlayers[]=['id'=>(int)$player['player_id'],'pseudo'=>$player['pseudo'],'x'=>(int)$player['x'],'y'=>(int)$player['y'],'field'=>$player['field']===null?null:(int)$player['field'],
        'grade'=>$player['chaine_grade'],'order'=>$player['sort_order']===null?null:(int)$player['sort_order'],
        'self'=>$focus['self']===(int)$player['player_id']]+($mapTimes?['speed'=>$speeds[(string)$player['player_id']]??null]:[]);
} ?>
<link rel="stylesheet" href="/assets/uptep-map.css?v=1"><script src="/assets/uptep-map.js?v=1" defer></script><script src="/assets/chaine-map.js?v=9" defer></script>
<section class="users-panel chaine-map-panel" aria-labelledby="chaine-map-title"><div class="users-panel-heading"><h2 id="chaine-map-title">Carte de l’alliance</h2><span class="user-count" data-map-count><?= count($mapPlayers) ?> membres</span></div>
<?php if(!$mapPlayers): ?><p class="chaine-empty">Aucun membre avec des coordonnées dans le dernier relevé.</p><?php else: ?>
<script type="application/json" id="chaine-map-data"><?= json_encode(['players'=>$mapPlayers,'grades'=>CHAINE_GRADES,'times'=>$mapTimes],JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) ?></script>
<?= uptepMapMarkup('chaine','chaine-map-title','Grade de chaîne','grade','Clic sur un membre pour mesurer une distance'.($mapTimes?' et un temps de trajet':'').' · molette ou +/− pour zoomer · glisser pour déplacer.') ?>
<?php endif; ?></section>
<?php $mapSection=ob_get_clean(); ?>
<?php foreach($groups as $group=>$tablePlayers): $outside=$group==='outside'; ?>
<section class="users-panel" aria-labelledby="chaine-title-<?= e($group) ?>"><div class="users-panel-heading"><h2 id="chaine-title-<?= e($group) ?>"><?= $outside?'Hors chaîne':'UPTEP · Serveur 5' ?></h2><span class="user-count"><?= count($tablePlayers) ?> membres</span><?php if($latest): ?><span class="chaine-updated">Dernier relevé : <?= e(chaineDate($latest)) ?> <span>(Paris)</span></span><?php endif; ?></div>
<?php if(!$tablePlayers): ?><p class="chaine-empty"><?= $outside?'Aucun membre hors chaîne.':'Aucun membre dans la chaîne.' ?></p><?php else: ?>
<div class="users-scroll" role="region" aria-label="<?= $outside?'Membres hors chaîne':'Membres et grades de la chaîne' ?>" tabindex="0"><table class="users-table chaine-table" data-chaine-group="<?= e($group) ?>"><thead><tr><th scope="col" aria-sort="none"><button class="table-sort" type="button" data-sort="player">Joueur<span class="sort-arrow" aria-hidden="true"></span></button></th><th scope="col" aria-sort="none"><button class="table-sort" type="button" data-sort="field">Terrain de chasse<span class="sort-arrow" aria-hidden="true"></span></button></th><th scope="col" aria-sort="ascending"><button class="table-sort" type="button" data-sort="grade">Grade de chaîne<span class="sort-arrow" aria-hidden="true"></span></button></th><th scope="col" aria-sort="none"><button class="table-sort" type="button" data-sort="movement">Position<span class="sort-arrow" aria-hidden="true"></span></button></th><?php if($canEdit): ?><th scope="col" aria-sort="none"><button class="table-sort" type="button" data-sort="order">Ordre<span class="sort-arrow" aria-hidden="true"></span></button></th><?php endif; ?></tr></thead><tbody>
<?php foreach($tablePlayers as $player): $row='rows['.(int)$player['player_id'].']'; $base=chaineBase($player); $draft=$drafts[(int)$player['player_id']]??null; if(($draft['base']??null)!==$base)$draft=null; $editGrade=$draft['grade']??$player['chaine_grade']??''; $editOrder=$draft['order']??(string)($player['sort_order']??''); $movement=$movements[(string)$player['player_id']]; $isSelf=$focus['self']===(int)$player['player_id']; $isTarget=in_array((int)$player['player_id'],$focus['targets'],true); ?>
<tr class="<?= $isSelf?'is-self':($isTarget?'is-target':'') ?>" data-movement="<?= e($movement['sort']) ?>" data-player-id="<?= (int)$player['player_id'] ?>" data-player="<?= e($player['pseudo']) ?>" data-field="<?= (int)$player['field'] ?>" data-grade="<?= e($player['chaine_grade']??'') ?>" data-order="<?= e((string)($player['sort_order']??'')) ?>" title="<?= e('Relevé du '.chaineDate($player['export_version'])) ?>"><th scope="row"><span class="user-display-name"><?= e($player['pseudo']) ?><?php if($isSelf): ?><span class="personal-badge">Vous</span><?php elseif($isTarget): ?><span class="personal-badge">À portée</span><?php endif; ?></span><?php if($player['on_holiday'] || $player['is_banned']): ?><span class="user-identifier"><?= e(implode(' · ',array_filter([$player['on_holiday']?'Vacances':null,$player['is_banned']?'Banni':null]))) ?></span><?php endif; ?></th><td class="chaine-field"><?= number_format((int)$player['field'],0,',',' ') ?></td>
<?php if($canEdit): ?>
<td><select data-grade="<?= e($editGrade) ?>" class="chaine-grade" name="<?= e($row) ?>[grade]" form="chaine-form" autocomplete="off" aria-label="<?= e('Grade de chaîne de '.$player['pseudo']) ?>"><option value="">Non attribué</option><?php foreach(CHAINE_GRADES as $grade): ?><option value="<?= e($grade) ?>" <?= $editGrade===$grade?'selected':'' ?>><?= e($grade) ?></option><?php endforeach; ?></select></td>
<td><span class="chain-move chain-move-<?= e($movement['kind']) ?>" role="img" aria-label="<?= e($movement['label']) ?>" title="<?= e($movement['label']) ?>"><span aria-hidden="true"><?= e($movement['symbol']) ?></span></span></td>
<td><input class="chaine-order" type="number" name="<?= e($row) ?>[sort_order]" min="1" max="999999" step="1" placeholder="—" value="<?= e($editOrder) ?>" form="chaine-form" autocomplete="off" aria-label="<?= e('Ordre de '.$player['pseudo']) ?>"><input type="hidden" name="<?= e($row) ?>[base]" value="<?= e($base) ?>" form="chaine-form" autocomplete="off"></td>
<?php else: ?><td><span data-grade="<?= e($player['chaine_grade']??'') ?>" class="chaine-badge <?= $player['chaine_grade']===null?'is-unassigned':'' ?>"><?= e($player['chaine_grade']??'Non attribué') ?><?php if($player['sort_order']!==null): ?><span class="chaine-badge-order"> · <?= (int)$player['sort_order'] ?></span><?php endif; ?></span></td><td><span class="chain-move chain-move-<?= e($movement['kind']) ?>" role="img" aria-label="<?= e($movement['label']) ?>" title="<?= e($movement['label']) ?>"><span aria-hidden="true"><?= e($movement['symbol']) ?></span></span></td><?php endif; ?>
</tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<span class="sr-only" data-sort-status aria-live="polite"></span></section><?php if($group==='main')echo $mapSection; ?><?php endforeach; ?>
<?php if($canEdit && $players): // One form for both tables; every field points to it with form="chaine-form". ?>
<form id="chaine-form" class="chaine-save" action="/chaine.php" method="post" autocomplete="off"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><span class="chaine-save-status" data-save-status role="status"></span><button class="save-user" type="submit">Enregistrer tout</button></form>
<?php endif; ?>
<section class="users-panel" aria-labelledby="departed-title"><div class="users-panel-heading"><h2 id="departed-title">Membres ayant quitté l’alliance</h2><span class="user-count"><?= count($departed) ?> membres</span></div>
<p class="users-help">Présents dans la base chaîne, mais absents des membres UPTEP du dernier relevé. La suppression retire uniquement leur fiche de la chaîne.</p>
<?php if(!$departed): ?><p class="chaine-empty">Aucun ancien membre à retirer.</p><?php else: ?>
<div class="users-scroll" tabindex="0" role="region" aria-label="Anciens membres de la chaîne"><table class="users-table"><thead><tr><th scope="col">Joueur</th><th scope="col">Grade de chaîne</th><th scope="col">Ordre</th><?php if($canEdit): ?><th scope="col">Action</th><?php endif; ?></tr></thead><tbody>
<?php foreach($departed as $member): ?><tr data-departed-id="<?= (int)$member['player_id'] ?>"><th scope="row"><span class="user-display-name"><?= e($member['pseudo']??('Joueur #'.$member['player_id'])) ?></span><span class="user-identifier">ID : <?= (int)$member['player_id'] ?></span></th><td><?= e($member['grade']??'Non attribué') ?></td><td><?= e((string)($member['sort_order']??'—')) ?></td>
<?php if($canEdit): ?><td><form method="post" action="/chaine.php"><input type="hidden" name="csrf" value="<?= e(csrf()) ?>"><input type="hidden" name="action" value="delete_departed"><input type="hidden" name="player_id" value="<?= (int)$member['player_id'] ?>"><input type="hidden" name="version" value="<?= (int)$member['version'] ?>"><button class="save-user" type="submit" aria-label="<?= e('Supprimer '.($member['pseudo']??$member['player_id']).' de la chaîne') ?>">Supprimer</button></form></td><?php endif; ?></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?></section>
<?php endif; ?></div>
<?php workspaceEnd(); ?>
