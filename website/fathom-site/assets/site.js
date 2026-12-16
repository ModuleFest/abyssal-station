(function(){
  var nav=document.querySelector('.nav');
  if(nav&&!nav.classList.contains('page')){
    var on=function(){nav.classList.toggle('solid',window.scrollY>40)};
    on();window.addEventListener('scroll',on,{passive:true});
  }
  var reduce=window.matchMedia&&matchMedia('(prefers-reduced-motion: reduce)').matches;
  var bb=document.querySelector('.bubbles');
  if(bb&&!reduce){
    for(var i=0;i<22;i++){
      var b=document.createElement('i'),z=4+Math.random()*14;
      b.style.cssText='left:'+(Math.random()*100)+'%;width:'+z+'px;height:'+z+'px;--dx:'+(Math.random()*60-30)+'px;animation-duration:'+(9+Math.random()*12)+'s;animation-delay:'+(-Math.random()*20)+'s;opacity:'+(.35+Math.random()*.5);
      bb.appendChild(b);
    }
  }
  var els=document.querySelectorAll('.reveal');
  if('IntersectionObserver' in window){
    var io=new IntersectionObserver(function(es){es.forEach(function(e){if(e.isIntersecting){e.target.classList.add('in');io.unobserve(e.target)}})},{rootMargin:'0px 0px -8% 0px'});
    els.forEach(function(e){io.observe(e)});
  }else{els.forEach(function(e){e.classList.add('in')})}
  var lb=document.querySelector('.lb'),btns=[].slice.call(document.querySelectorAll('[data-full]')),cur=0;
  if(lb&&lb.showModal&&btns.length){
    var img=lb.querySelector('img');
    var show=function(i){cur=(i+btns.length)%btns.length;img.src=btns[cur].getAttribute('data-full');img.alt=btns[cur].getAttribute('data-alt')||''};
    btns.forEach(function(b,i){b.addEventListener('click',function(){show(i);lb.showModal()})});
    lb.querySelector('.x').onclick=function(){lb.close()};
    lb.querySelector('.p').onclick=function(){show(cur-1)};
    lb.querySelector('.n').onclick=function(){show(cur+1)};
    lb.addEventListener('click',function(e){if(e.target===lb)lb.close()});
    lb.addEventListener('keydown',function(e){if(e.key==='ArrowLeft')show(cur-1);if(e.key==='ArrowRight')show(cur+1)});
  }
})();
