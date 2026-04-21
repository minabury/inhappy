(function( $ ) {
	$(function(){

			$(".section31 a").mouseenter(function(){
				$(this).find("img.off").hide();
				$(this).find("img.on").show();
			});
			$(".section31 a").mouseleave(function(){
				$(this).find("img.on").hide();
				$(this).find("img.off").show();
			});
			
			$(".section7 a").mouseenter(function(){
				$(this).find("img.off").hide();
				$(this).find("img.on").show();
			});
			$(".section7 a").mouseleave(function(){
				$(this).find("img.on").hide();
				$(this).find("img.off").show();
			});
			$(".hide_title").hide();
			$(".section5 li").mouseenter(function(){
				$(this).find(".hide_title").fadeIn(300);
			})
			$(".section5 li, .hide_title").mouseleave(function(){
				$(".hide_title").fadeOut(300);
			})
		})


$(function() {
			var state = true;
			$(".menu-bt-wrapper, .mb_nav_bg").on("click", function(event) {
				event.preventDefault();
				event.stopPropagation();
				if ( state ) {
					$(".menu-bt-wrapper").addClass("menu-open");
					$(".mb_nav_bg").fadeIn(200);
					$(".mb_nav_view" ).animate({right:0,}, 500, "easeOutQuint").addClass("ovf");
					$(".menu-bt-wrapper" ).animate({left:240,}, 500, "easeOutQuint");
					$(".menu-bt-wrapper").css({"position":"relative"});
					$("body").addClass("bfixed");
				} else {
					$(".menu-bt-wrapper").removeClass("menu-open");
					$(".mb_nav_bg").fadeOut(200);
					$(".mb_nav_view" ).animate({right:-300,}, 500, "easeOutQuint").removeClass("ovf");
					$(".menu-bt-wrapper" ).animate({left:-32,}, 500, "easeOutQuint");
					$(".menu-bt-wrapper").css({"position":"absolute"});
					$("body").removeClass("bfixed");
				}
				state = !state;
			});
	$( window ).resize( function() {
		  if( $(window).width() < 900 ){
			state = true;
  			} else {
			if ( state ) {
				$(".menu-bt-wrapper").removeClass("menu-open");
				$(".mb_nav_bg").fadeOut(200);
				$(".mb_nav_view").animate({right:-300,}, 500, "easeOutQuint").removeClass("ovf");
				$("body").removeClass("bfixed");
				$(".mb_nav_view .bottom > ul > li > ul").css({"display":"none"});
				$(".mb_nav_view .bottom > ul > li").removeClass("suv-open");
			} 
			state = !state;
			}
});
});

		$(function(){
			var topmenu = $('.nav ul li'),
				topmenus = $('.navi ul > li > ul > li'),
				topmenuss = $('.navi ul > li > ul > li:last-child');
			topmenus.bind('mouseenter focusin',function(){
				$(this).parent().parent().find('.main').addClass('point');
				$(this).parent().parent().find('ul').css({display: 'block'});
			});
			topmenu.bind('mouseenter focusin',function(){
				$(this).find('ul').slideDown(400);
				$(this).find('.main').addClass('point');
			});	
			topmenu.bind('mouseleave',function(){
				$(this).find('ul').slideUp(400);
				$(this).find('.main').removeClass('point');
			});
			topmenu.find('ul').bind('focusin',function(){
				$(this).find('.main').addClass('point');
			});
			topmenu.find('ul').bind('focusout',function(){
				$(this).parent().find('.main').removeClass('point');
			});	
			topmenuss.bind('focusout',function(){
				$(this).parent().parent().find('ul').slideUp(400);
			});
			$(".mb_nav_view .bottom > ul > li > a").on("click", function() {
				if($(".mb_nav_view .bottom > ul > li > a").is(":visible")) {
					$(this).parent().toggleClass("suv-open");
					$(this).parent().siblings().removeClass("suv-open");
				} 
				$(this).parent().find("ul").slideToggle(400).parent().siblings().find("ul").slideUp(400);
			});
		})

		$(window).scroll(function () {
			var obj = $('.nav');
			var obj2 = $('.sub_menu');
			if (obj.length > 0) {
				if (obj.hasClass('pfixed') && obj.data('top') > $(window).scrollTop()) {
					obj.removeClass('pfixed').css('top', 0);
				}
				else if (obj.offset().top < $(window).scrollTop()) {
					obj.data('top', obj.offset().top ).css('top', 0).addClass('pfixed');
				}
			}
			if (obj2.length > 0) {
				if (obj2.hasClass('pfixed2') && obj2.data('top') > $(window).scrollTop()) {
					obj2.removeClass('pfixed2').css('top', 92);
				}
				else if (obj2.offset().top < $(window).scrollTop()) {
					obj2.data('top', obj2.offset().top ).css('top', 92).addClass('pfixed2');
				}
			}
		});

		$(document).ready(function(){
		    try
		    {
		        $('.bxslider').bxSlider({
		          auto: true,
		          autoControls: true,
		          pause: 10000,
		          slideMargin: 20,
		          pager:false,
		          mode:"fade"
		        });

		        $('#camera_wrap_1').camera({
		            hover: false,
		            thumbnails: false,
		            time: 10000,
		            transPeriod: 2500,
		            height: '58%',
		            fx: 'simpleFade'
		        });
		    }
		    catch (e)
		    {
		    }
		});
})(jQuery);