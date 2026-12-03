function get(id){return document.getElementById(id);}
function show_box(id){get(id).style.display="block";}
function show_hide_box(id){estado=get(id).style.display; if(estado=="none"){get(id).style.display="block"}else{get(id).style.display="none";}}
function hide_box(id){get(id).style.display="none";}
function frm_enviar(id){get(id).submit();}

function nuevoAjax(){ 
	var xmlhttp=false;
	try{xmlhttp=new ActiveXObject("Msxml2.XMLHTTP");}
	catch(e){
		try{xmlhttp=new ActiveXObject("Microsoft.XMLHTTP");}
		catch(E){if(!xmlhttp && typeof XMLHttpRequest!='undefined') xmlhttp=new XMLHttpRequest();}
	}
	return xmlhttp; 
}

function carga_seleccion(ses,reg,cam){
	show_box("box_sel");
  var url="sys_ajax.php?s="+ses+"&p=seleccion&r="+reg+"&cam="+cam;
  var ajax=nuevoAjax();
  ajax.open("POST", url, true);
  ajax.onreadystatechange=function(){
    if(ajax.readyState==1){get("box_sel").innerHTML="<SPAN CLASS='txt_inf blink'>... procesando ...</SPAN>";}
    if(ajax.readyState==4){get("box_sel").innerHTML=ajax.responseText;}
  }
  ajax.send(null);
}

function solicitar_clave(){
	get("respuesta").innerHTML="<P CLASS='txt_inf blink'>... procesando ...</P>";
	let usr=get("usr").value;
  var url="../pass.php?p=solicitar_clave&u="+usr;
  var ajax=nuevoAjax();
  ajax.open("POST", url, true);
  ajax.onreadystatechange=function(){
    if(ajax.readyState==4){
			if(ajax.responseText==""){
				get("respuesta").innerHTML="<P CLASS='txt_err'>No se pudo procesar la solicitud, intente m&aacute;s tarde.</SPAN>";
			}else{
				get("respuesta").innerHTML=ajax.responseText; get("usr").value="";}
			}
  }
  ajax.send(null);
}

function limpia(id){
	get(id).innerHTML="";
}

function frm_enviar(id){
	show_box("loading");
  get(id).submit();
}

function frm_upload(){
  var str1=get("frm_archivo").value;
  var str2=str1.substr(12);
  get("frm_txt_archivo").value=str2;
}