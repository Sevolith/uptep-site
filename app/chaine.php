<?php
declare(strict_types=1);
const CHAINE_SERVER = 's5';
const CHAINE_GRADES = ['Grenier','Passeur','Chasseur','A flooder','Ne pas toucher','Hors chaîne'];
function chaineOrderCompare(array $a,array $b): int {
    $x=$a['sort_order']??null;$y=$b['sort_order']??null;
    if($x===null)return $y===null?0:1;
    if($y===null)return -1;
    return ($a['chaine_grade']==='Passeur'?-1:1)*($x<=>$y);
}
/** Compare the TDC ranking with the saved chain, independently of table sorting. */
function chaineMovements(array $players): array {
    $grades=['Grenier'=>0,'Passeur'=>1,'Chasseur'=>2];
    $eligible=array_values(array_filter($players,static fn(array $p):bool=>isset($grades[$p['chaine_grade']??'']) && $p['field']!==null));
    $result=[];
    foreach($players as $player) {
        $id=(string)$player['player_id'];
        if(!isset($grades[$player['chaine_grade']??''])) {
            $result[$id]=['kind'=>'excluded','symbol'=>'—','sort'=>'','label'=>$player['chaine_grade']===null?'Attribue un grade de chaîne pour calculer la position.':'Ce grade ne participe pas au classement Grenier, Passeur, Chasseur.'];continue;
        }
        if($player['field']===null) {$result[$id]=['kind'=>'excluded','symbol'=>'—','sort'=>'','label'=>'Terrain de chasse indisponible.'];continue;}
        $actualStart=1;$actualEqual=0;$targetStart=1;$targetEqual=0;
        foreach($eligible as $other) {
            if((int)$other['field']>(int)$player['field'])$actualStart++;
            if((int)$other['field']===(int)$player['field'])$actualEqual++;
            $cmp=($grades[$other['chaine_grade']]<=>$grades[$player['chaine_grade']]) ?: chaineOrderCompare($other,$player);
            if($cmp<0)$targetStart++;
            if($cmp===0)$targetEqual++;
        }
        // Equal TDCs and equal chain orders are interchangeable: no arbitrary arrow.
        $actualEnd=$actualStart+$actualEqual-1;$targetEnd=$targetStart+$targetEqual-1;
        $kind=$actualStart>$targetEnd?'up':($actualEnd<$targetStart?'down':'aligned');
        $label=['up'=>'Monter','down'=>'Descendre','aligned'=>'À sa place'][$kind];
        $actual=$actualStart===$actualEnd?(string)$actualStart:$actualStart.'–'.$actualEnd;
        $target=$targetStart===$targetEnd?(string)$targetStart:$targetStart.'–'.$targetEnd;
        $result[$id]=['kind'=>$kind,'symbol'=>['up'=>'↑','down'=>'↓','aligned'=>'✓'][$kind],'sort'=>['up'=>'-1','down'=>'1','aligned'=>'0'][$kind],
            'label'=>$label.' · Position par terrain de chasse : '.$actual.' ; position prévue : '.$target.' (parmi les Greniers, Passeurs et Chasseurs).'];
    }
    return $result;
}
function chainePlayers(): array {
    $q = db(true)->prepare("SELECT server,player_id,pseudo,field,x,y,imported_at,grade AS game_grade,on_holiday,is_banned,export_version FROM players WHERE server = ? AND upper(alliance_tag) = 'UPTEP' AND is_present = true ORDER BY lower(pseudo),player_id");
    $q->execute([CHAINE_SERVER]);
    return $q->fetchAll(PDO::FETCH_ASSOC);
}
function chaineDate(string $version): string {
    $date = DateTimeImmutable::createFromFormat('!YmdHi',trim($version),new DateTimeZone('UTC'));
    return $date ? $date->setTimezone(new DateTimeZone('Europe/Paris'))->format('d/m/Y à H:i') : 'Date indisponible';
}
function saveChaine(array $actor, int $playerId, int $version, string $grade, ?int $order): void {
    if ($playerId < 1 || $version < 0 || ($grade !== '' && !in_array($grade,CHAINE_GRADES,true)) || ($order !== null && ($order < 1 || $order > 999999))) throw new DomainException('Grade ou ordre invalide.',422);
    $p=db();$p->beginTransaction();
    try {
        $q=$p->prepare('SELECT is_chaine,status,must_change_password,session_version FROM users WHERE id = ? FOR SHARE');
        $q->execute([$actor['id']]);$current=$q->fetch(PDO::FETCH_ASSOC);
        if (!$current || !$current['is_chaine'] || $current['status'] !== 'active' || $current['must_change_password'] || (int)$current['session_version'] !== (int)$actor['session_version']) throw new DomainException('Le droit chaine est nécessaire pour modifier ce tableau.',403);
        $q=db(true)->prepare("SELECT pseudo FROM players WHERE server = ? AND player_id = ? AND upper(alliance_tag) = 'UPTEP' AND is_present = true");
        $q->execute([CHAINE_SERVER,$playerId]);
        $pseudo=$q->fetchColumn();
        if ($pseudo===false) throw new DomainException('Ce joueur ne fait plus partie des membres UPTEP présents dans le dernier relevé.',409);
        if ($version===0) {
            $q=$p->prepare('INSERT INTO chaine_members (server,player_id,pseudo,grade,sort_order,updated_by) VALUES (?,?,?,?,?,?) ON CONFLICT (server,player_id) DO NOTHING RETURNING version');
            $q->execute([CHAINE_SERVER,$playerId,$pseudo,$grade===''?null:$grade,$order,$actor['id']]);
        } else {
            $q=$p->prepare('UPDATE chaine_members SET pseudo=?,grade=?,sort_order=?,updated_by=?,updated_at=now(),version=version+1 WHERE server=? AND player_id=? AND version=? RETURNING version');
            $q->execute([$pseudo,$grade===''?null:$grade,$order,$actor['id'],CHAINE_SERVER,$playerId,$version]);
        }
        if (!$q->fetchColumn()) throw new DomainException('Cette ligne a été modifiée entre-temps. Vérifie les valeurs actualisées avant de réessayer.',409);
        $p->commit();
    } catch(Throwable $error) {if($p->inTransaction())$p->rollBack();throw $error;}
}

/** Saved state a row was rendered from: lets the server see which rows were edited, and detect conflicts. */
function chaineBase(array $player): string {
    return (int)($player['version']??0).'|'.($player['sort_order']??'').'|'.($player['chaine_grade']??'');
}
/** Edited rows of the submitted table as [player id => [version, grade, order]], or null if any of them is invalid. */
function chaineChanges(array $rows): ?array {
    $changes=[];
    foreach($rows as $id=>$row) {
        if(!is_int($id) || $id<1 || !is_array($row))return null;
        foreach(['grade','sort_order','base'] as $key)if(!is_string($row[$key]??null))return null;
        $base=explode('|',$row['base'],3);if(count($base)!==3)return null;
        $version=filter_var($base[0],FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);if($version===false)return null;
        if($row['grade']===$base[2] && $row['sort_order']===$base[1])continue;
        $order=$row['sort_order']===''?null:filter_var($row['sort_order'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>999999]]);
        if($order===false || ($row['grade']!=='' && !in_array($row['grade'],CHAINE_GRADES,true)))return null;
        $changes[$id]=['version'=>$version,'grade'=>$row['grade'],'order'=>$order];
    }
    return $changes;
}
/** Submitted values to show again after a failed save, with the state they were typed against. */
function chaineDrafts(array $rows): array {
    $drafts=[];
    foreach($rows as $id=>$row)if(is_array($row) && is_string($row['grade']??null) && is_string($row['sort_order']??null) && is_string($row['base']??null))
        $drafts[$id]=['base'=>$row['base'],'grade'=>$row['grade'],'order'=>$row['sort_order']];
    return $drafts;
}
/** Save each edited row on its own, so that one conflict does not discard the other edits. */
function saveChaineRows(array $actor,array $changes): array {
    $names=[];foreach(chainePlayers() as $player)$names[(int)$player['player_id']]=$player['pseudo'];
    $result=['saved'=>0,'rejected'=>[]];
    foreach($changes as $id=>$change) {
        try {saveChaine($actor,$id,$change['version'],$change['grade'],$change['order']);$result['saved']++;}
        catch(DomainException $error) {
            if($error->getCode()!==409)throw $error;
            $result['rejected'][]=$names[$id]??('Joueur #'.$id);
        }
    }
    return $result;
}

/** Delete only a saved chain row whose player is no longer a current UPTEP member. */
function deleteDepartedChaine(array $actor,int $playerId,int $version): void {
    if($playerId<1 || $version<1)throw new DomainException('Ligne invalide.',422);
    $p=db();$p->beginTransaction();
    try {
        $q=$p->prepare('SELECT is_chaine,status,must_change_password,session_version FROM users WHERE id=? FOR SHARE');$q->execute([$actor['id']]);$current=$q->fetch(PDO::FETCH_ASSOC);
        if(!$current || !$current['is_chaine'] || $current['status']!=='active' || $current['must_change_password'] || (int)$current['session_version']!==(int)$actor['session_version'])throw new DomainException('Le droit chaine est nécessaire pour supprimer cette ligne.',403);
        $q=$p->prepare('SELECT version FROM chaine_members WHERE server=? AND player_id=? FOR UPDATE');$q->execute([CHAINE_SERVER,$playerId]);$saved=$q->fetchColumn();
        if($saved===false || (int)$saved!==$version)throw new DomainException('Cette ligne a changé. Recharge la page avant de réessayer.',409);
        $q=db(true)->prepare("SELECT 1 FROM players WHERE server=? AND player_id=? AND upper(alliance_tag)='UPTEP' AND is_present=true");$q->execute([CHAINE_SERVER,$playerId]);
        if($q->fetchColumn())throw new DomainException('Ce joueur est toujours dans l’alliance : sa ligne ne peut pas être supprimée.',409);
        $q=$p->prepare('DELETE FROM chaine_members WHERE server=? AND player_id=? AND version=?');$q->execute([CHAINE_SERVER,$playerId,$version]);
        $p->commit();
    } catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
}
