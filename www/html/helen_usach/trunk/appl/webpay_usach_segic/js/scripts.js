$(document).ready(function(){

	var url = window.location.pathname, 
	urlRegExp = new RegExp(url.replace(/\/$/,'') + "$"); // create regexp to match current url pathname and remove trailing slash if present as it could collide with the link in navigation in case trailing slash wasn't present there
	// now grab every link from the navigation
	$('.menu a').each(function(){
			// and test its normalized href against the url pathname regexp
			if(urlRegExp.test(this.href.replace(/\/$/,''))){
					$(this).children('.submenu').css('display', 'block');
					$(this).addClass('active');
			}
	});
	
	$('.menu li a').click(function(event){
		var elem = $(this).next();
		if(elem.is('ul')){
			event.preventDefault();
			$('.menu ul:visible').not(elem).slideUp();
			$('.menu a').removeClass('active');
			$(this).addClass('active');
			elem.slideToggle();
		}
	});	
});