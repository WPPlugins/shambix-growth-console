/* Set theme before paint (light default; honours a saved choice). WP also sets data-theme server-side. */
(function(){try{var h=document.documentElement;if(!h.getAttribute("data-theme")){var v=localStorage.getItem("sgc:theme");v=v?JSON.parse(v):null;h.setAttribute("data-theme",(v==="dark"||v==="light")?v:"light");}}catch(e){document.documentElement.setAttribute("data-theme","light");}})();
