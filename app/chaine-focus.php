<?php
declare(strict_types=1);
require_once __DIR__.'/trajets.php';
require_once __DIR__.'/movements.php';
/** Research « Vitesse d'attaque » du compte du viewer (user_stats), 0 si inconnue. */
function chaineViewerSpeed(int $playerId): int {
    $q=db()->prepare("SELECT s.data->'research'->>'vitesse_attaque' AS speed FROM users u JOIN user_stats s ON s.user_id=u.id WHERE u.game_player_id=? AND u.status='active' ORDER BY s.updated_at DESC LIMIT 1");
    $q->execute([$playerId]);$speed=$q->fetchColumn();
    return is_string($speed)&&preg_match('/\A[0-9]{1,3}\z/',$speed)?(int)$speed:0;
}
/** Highlights depend on the saved hierarchy, not the current visual table sort. */
function chaineFocus(array $players, ?int $playerId): array {
    $result=['self'=>null,'targets'=>[],'reason'=>'unlinked'];
    if($playerId===null)return $result;
    $self=null;
    foreach($players as $player)if((int)$player['player_id']===$playerId){$self=$player;break;}
    if(!$self){$result['reason']='absent';return $result;}
    $result['self']=$playerId;$result['reason']='ready';
    $grades=['Grenier'=>0,'Passeur'=>1,'Chasseur'=>2,'A flooder'=>3];
    if(!in_array($self['chaine_grade'],['Grenier','Passeur','Chasseur'],true)){$result['reason']='unranked';return $result;}
    $own=(int)($self['field']??0);
    if($own<1 || $self['on_holiday'] || $self['is_banned']){$result['reason']='unavailable';return $result;}
    // Exact inclusive 50%–300% interval, avoiding bigint overflow.
    $min=intdiv($own,2)+$own%2;
    $max=$own>intdiv(PHP_INT_MAX,3)?PHP_INT_MAX:$own*3;
    foreach($players as $target) {
        $id=(int)$target['player_id'];$grade=$target['chaine_grade'];
        if($id===$playerId || !isset($grades[$grade??'']) || $target['on_holiday'] || $target['is_banned'])continue;
        $gradeComparison=$grades[$grade]<=>$grades[$self['chaine_grade']];
        $below=$gradeComparison>0 || ($gradeComparison===0 && $self['sort_order']!==null && $target['sort_order']!==null && ($self['chaine_grade']==='Passeur'?(int)$target['sort_order']<(int)$self['sort_order']:(int)$target['sort_order']>(int)$self['sort_order']));
        $field=(int)($target['field']??0);
        if($below && $field>0 && $field>=$min && $field<=$max)$result['targets'][]=$id;
    }
    return $result;
}

/** Plan de chasses contre les cibles de flood du viewer. Chaque chasse rapporte min(fourmis envoyées, 20 % du TDC
 * courant de la cible) cm² (1 cm² par fourmi, plafond 20 %) ; on s'arrête quand la cible sort de la portée
 * 50 %–300 %, quand les slots ou les fourmis sont épuisés. Les joueurs signalés « à descendre » par
 * chaineMovements() (TDC trop haut pour leur place) sont prioritaires. Retourne au plus 5 cibles. */
function chaineFloodPlan(array $players, ?int $playerId, int $army, int $slots, array $movements): array {
    $focus=chaineFocus($players,$playerId);
    if($focus['reason']!=='ready'||$army<1||$slots<1)return ['reason'=>$focus['reason'],'targets'=>[]];
    $self=null;foreach($players as $p)if((int)$p['player_id']===$playerId){$self=$p;break;}
    $own=(int)$self['field'];
    $byId=[];foreach($players as $p)$byId[(int)$p['player_id']]=$p;
    // TDC effectifs à l'arrivée : temps de trajet viewer→cible, puis field + chasses déclarées arrivant avant l'arrivée.
    $speed=chaineViewerSpeed((int)$playerId);
    $now=time();
    $huntGains=movementsHuntGains(array_merge([(string)$playerId],array_map('strval',$focus['targets'])));
    $imported=[];
    foreach($players as $p)if($p['imported_at']!==null)$imported[(string)$p['player_id']]=movementsTime($p['imported_at']);
    $usedArmy=0;$usedSlots=0;$targets=[];
    // Allocation dans l'ordre de priorité : les joueurs à descendre d'abord, puis les plus gros TDC.
    $ordered=$focus['targets'];
    usort($ordered,static function($a,$b)use($byId,$movements):int{
        $da=(($movements[$a]['kind']??'')==='down')?0:1;$db=(($movements[$b]['kind']??'')==='down')?0:1;
        return $da<=>$db ?: (int)$byId[$b]['field']<=>(int)$byId[$a]['field'];
    });
    foreach($ordered as $tid){
        if($usedSlots>=$slots||$usedArmy>=$army)break;
        $t=$byId[$tid];$tfield=(int)$t['field'];$origField=$tfield;
        $travel=($self['x']===null||$self['y']===null||$t['x']===null||$t['y']===null)?['distance'=>null,'seconds'=>null]:trajetsTravel($self,$t,$speed);
        $arrival=$travel['seconds']===null?null:$now+$travel['seconds'];
        $ownAt=movementsEffectiveField($own,$imported[(string)$playerId]??null,$huntGains[(string)$playerId]??[],$arrival);
        $tAt=movementsEffectiveField($tfield,$imported[(string)$tid]??null,$huntGains[(string)$tid]??[],$arrival);
        // À l'arrivée, la cible doit toujours être dans la portée 50 %–300 %, sinon le flood n touchera rien.
        $arrivalOk=$arrival===null?null:(($ownAt!==null&&$tAt!==null&&$ownAt>0&&$tAt>0)?($tAt>=intdiv($ownAt,2)+$ownAt%2&&$tAt<=$ownAt*3):null);
        $hunts=[];$gain=0;
        while($arrivalOk!==false&&$usedSlots<$slots&&$usedArmy<$army&&$tfield>0&&$tfield>=intdiv($own,2)+$own%2&&$tfield<=$own*3){
            $cap=intdiv($tfield,5);if($cap<1)break;
            $ants=min($army-$usedArmy,$cap);if($ants<1)break;
            $hunts[]=$ants;$gain+=$ants;$usedArmy+=$ants;$usedSlots++;$own+=$ants;$tfield-=$ants;
        }
        $targets[]=['id'=>$tid,'pseudo'=>$t['pseudo'],'field'=>$origField,'hunts'=>$hunts,'gain'=>$gain,
            'down'=>($movements[$tid]['kind']??'')==='down','travel_seconds'=>$travel['seconds'],'arrival_ok'=>$arrivalOk];
    }
    // Gain prioritaire, avec un bonus aux joueurs à descendre dans la chaîne.
    usort($targets,static fn(array $a,array $b):int=>(($b['down']?15:10)*$b['gain'])<=> (($a['down']?15:10)*$a['gain']) ?: $b['gain']<=>$a['gain'] ?: strnatcasecmp($a['pseudo'],$b['pseudo']));
    return ['reason'=>'ready','self'=>$playerId,'own'=>(int)$self['field'],'targets'=>array_slice($targets,0,5),'army_left'=>$army-$usedArmy,'slots_left'=>$slots-$usedSlots];
}
