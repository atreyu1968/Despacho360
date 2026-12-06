<?php
// Bounded lookups. Each type is explicitly allowlisted; no user-supplied SQL identifiers.
function lookup_query(string $kind,string $search,int $page=1,int $client=0,int $selected=0):array{
 $args=[];$where=[];$label='name';
 switch($kind){
  case 'clients':$from='clients';$order='name,id';break;
  case 'cases':case 'open-cases':case 'client-cases':
   $from='cases';$label='title';$order='id DESC';
   if($kind==='open-cases')$where[]="status<>'Cerrado'";
   if($kind==='client-cases'){$where[]='client_id=?';$args[]=$client;}
   break;
  default:throw new RuntimeException('Selector no disponible.');
 }
 $baseWhere=$where;$baseArgs=$args;
 if($search!==''){$where[]="(instr(lower($label),lower(?))>0 OR CAST(id AS TEXT)=?)";$args[]=$search;$args[]=$search;}
 $clause=$where?' WHERE '.implode(' AND ',$where):'';
 $offset=(max(1,min(1000,$page))-1)*30;
 $items=rows("SELECT id,$label label FROM $from".$clause." ORDER BY $order LIMIT 31 OFFSET $offset",$args);
 $more=count($items)>30;if($more)array_pop($items);
 // Preserve a selected item even if outside this page or search.
 if($selected&&!in_array($selected,array_map(fn($r)=>(int)$r['id'],$items),true)){
  $baseWhere[]='id=?';$baseArgs[]=$selected;
  $r=q("SELECT id,$label label FROM $from WHERE ".implode(' AND ',$baseWhere),$baseArgs)->fetch();
  if($r)array_unshift($items,$r);
 }
 return ['items'=>$items,'more'=>$more];
}
function lookup_field(string $name,string $label,string $kind,int $selected=0,bool $required=true,int $client=0,string $empty='Seleccione…'):string{
 $data=lookup_query($kind,'',1,$client,$selected);
 $html='<div class="lookup" data-kind="'.e($kind).'" data-client="'.e($client).'" data-more="'.($data['more']?'1':'0').'"><label>'.e($label).'<select name="'.e($name).'" '.($required?'required':'').'><option value="">'.e($empty).'</option>';
 foreach($data['items'] as $r)$html.='<option value="'.e($r['id']).'" '.($selected===(int)$r['id']?'selected':'').'>'.e($r['label']).'</option>';
 $html.='</select></label><div class="lookup-tools" hidden><label>Buscar '.e(mb_lookup_lower($label)).'<input type="search" maxlength="150" placeholder="Nombre o código" autocomplete="off"></label><div class="lookup-buttons"><button type="button" class="lookup-search">Buscar</button><button type="button" class="lookup-prev" disabled>Anterior</button><button type="button" class="lookup-next" '.($data['more']?'':'disabled').'>Siguiente</button></div><small role="status" aria-live="polite"></small></div>';
 if($data['more'])$html.='<noscript><small>Active JavaScript para buscar fuera de los primeros 30 resultados.</small></noscript>';
 return $html.'</div>';
}
function mb_lookup_lower(string $label):string{return function_exists('mb_strtolower')?mb_strtolower($label):strtolower($label);}
function lookup_endpoint(bool $admin,?array $actor):never{
 $kind=is_string($_GET['kind']??null)?$_GET['kind']:'';
 $allowed=$admin&&in_array($kind,['clients','cases','open-cases','client-cases'],true)||($kind==='clients'&&($actor['role']??'')==='Recepción');
 if(!$allowed){http_response_code(403);exit('Acceso restringido.');}
 if($_SERVER['REQUEST_METHOD']!=='GET'){http_response_code(405);header('Allow: GET');exit;}
 $search=is_string($_GET['q']??null)?trim($_GET['q']):'';
 if(strlen($search)>150){http_response_code(400);exit('Búsqueda demasiado larga.');}
 $page=filter_var($_GET['pg']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>1000]])?:1;
 $client=filter_var($_GET['client']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
 $selected=filter_var($_GET['selected']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
 // Only minimal identifier and display name/title. Never email, NIF, notes or documents.
 $result=lookup_query($kind,$search,$page,$client,$selected);
 header('Content-Type: application/json; charset=UTF-8');
 echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);exit;
}
