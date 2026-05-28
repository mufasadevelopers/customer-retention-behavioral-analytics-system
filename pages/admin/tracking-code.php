<?php
require_once '../../config/database.php';
require_once '../../includes/functions.php';
requireBusinessOwner();

$adminId = getAdminId();
$db = new Database();
$conn = $db->getConnection();

$websites = [];
$result = $conn->query("SELECT * FROM websites WHERE admin_id = $adminId ORDER BY id DESC");
while ($row = $result->fetch_assoc()) {
    $websites[] = $row;
}

$websiteId = (int)($_GET['id'] ?? 0);
$trackingCode = '';
$websiteName = '';
$websiteUrl = '';
$trackingOptions = [
    'track_pageviews' => 1,
    'track_clicks' => 1,
    'track_forms' => 1,
    'track_ecommerce' => 1,
    'capture_email_popup' => 0
];

foreach ($websites as $site) {
    if ($site['id'] == $websiteId) {
        $trackingCode = $site['tracking_code'];
        $websiteName = $site['website_name'];
        $websiteUrl = $site['website_url'];
        $trackingOptions = [
            'track_pageviews' => (int)($site['track_pageviews'] ?? 1),
            'track_clicks' => (int)($site['track_clicks'] ?? 1),
            'track_forms' => (int)($site['track_forms'] ?? 1),
            'track_ecommerce' => (int)($site['track_ecommerce'] ?? 1),
            'capture_email_popup' => (int)($site['capture_email_popup'] ?? 0)
        ];
        break;
    }
}

$trackingSnippet = '';
if ($trackingCode) {
    $optionsJson = json_encode($trackingOptions, JSON_UNESCAPED_SLASHES);
    $trackingSnippet = <<<HTML
<script>
(function(){var c="$trackingCode",u="http://localhost/fyp/tracking/collect.php",o=$optionsJson,vk="cras_visitor_"+c,ek="cras_email_"+c,nk="cras_name_"+c,cu={email:localStorage.getItem(ek)||"",name:localStorage.getItem(nk)||"",id:""},pt="",at="",sm={},tm=0,ars=0;
function id(){var v=localStorage.getItem(vk);if(!v){v="cras_"+Date.now()+"_"+Math.random().toString(16).slice(2);localStorage.setItem(vk,v)}return v}
function valid(e){return /^[^\\s@]+@[^\\s@]+\\.[^\\s@]+$/.test((e||"").trim())}
function pageType(){if(pt)return pt;var b=(document.body&&document.body.className||"").toString().toLowerCase(),p=location.pathname.toLowerCase(),h=location.href;if(/checkout|cart|order-received|thank-you/i.test(h))pt="ecommerce";else if(/single-post|post-template|article/.test(b)||document.querySelector("article"))pt="blog_article";else if(/category|tag|archive/.test(b)||/\\/category\\/|\\/tag\\//.test(p))pt="blog_listing";else pt="page";return pt}
function title(){if(at)return at;var h=document.querySelector("article h1,.entry-title,h1");at=(h?h.innerText.trim().slice(0,160):document.title);return at}
function send(t,d){d=d||{};d.page_type=d.page_type||pageType();if(t==="pageview"){if(!o.track_pageviews)return;d.page=location.pathname;d.title=document.title;if(o.track_ecommerce&&/checkout/i.test(location.href))t="checkout_view";if(o.track_ecommerce&&/order-received|thank-you|success/i.test(location.href))t="purchase"}if((t==="click"||t==="checkout_click"||t==="external_link_click")&&!o.track_clicks)return;if((t==="form_submit"||t==="checkout_submit"||t==="newsletter_signup"||t==="comment_submit"||t==="site_search")&&!o.track_forms)return;if((t==="scroll_depth"||t==="article_read")&&!o.track_pageviews)return;if(["add_to_cart","checkout_view","checkout_submit","purchase","order_complete"].indexOf(t)>-1&&!o.track_ecommerce)return;var p={code:c,type:t,data:d,url:location.href,referrer:document.referrer,userAgent:navigator.userAgent,timestamp:new Date().toISOString(),sessionId:id(),customerEmail:cu.email||"",customerName:cu.name||"",externalId:cu.id||""},s=JSON.stringify(p);if(navigator.sendBeacon)navigator.sendBeacon(u,new Blob([s],{type:"application/json"}));else fetch(u,{method:"POST",headers:{"Content-Type":"application/json"},body:s,keepalive:true})}
window.CRAS=window.CRAS||{};window.CRAS.identify=function(x){cu=x||{};if(cu.email)localStorage.setItem(ek,cu.email);if(cu.name)localStorage.setItem(nk,cu.name);send("identify",cu)};
function cap(i){var e=(i&&i.value||"").trim();if(!valid(e))return 0;var f=i.closest?i.closest("form"):null,n=f?f.querySelector('input[name*="name" i],input[name*="first" i],input[name*="billing_first_name" i]'):null;window.CRAS.identify({email:e,name:n&&n.value?n.value.trim():"",id:e});return 1}
document.addEventListener("change",function(e){var t=e.target;if(t&&t.matches&&t.matches('input[type="email"],input[name*="email" i]'))cap(t)});
document.addEventListener("submit",function(e){var f=e.target,i=f&&f.querySelector?f.querySelector('input[type="email"],input[name*="email" i]'):null;if(i)cap(i);var x=((f&&(f.id+" "+f.className+" "+(f.action||"")))||"").toLowerCase(),s=f&&f.querySelector?f.querySelector('input[type="search"],input[name="s"],input[name="q"],input[name*="search" i]'):null;if(s)send("site_search",{query:s.value||""});else if(/newsletter|subscribe|mailchimp|email/.test(x))send("newsletter_signup");else if(/comment/.test(x))send("comment_submit");else if(/checkout/i.test(location.href)||(f&&/checkout/i.test(f.action||"")))send("checkout_submit");else send("form_submit")},true);
window.CRAS.showEmailPopup=function(){if(localStorage.getItem(ek)||document.getElementById("cras-email-popup"))return;var b=document.createElement("div");b.id="cras-email-popup";b.innerHTML='<div style="position:fixed;right:20px;bottom:20px;z-index:999999;background:#fff;border:1px solid #ddd;box-shadow:0 8px 24px rgba(0,0,0,.18);padding:18px;border-radius:8px;max-width:320px;font-family:Arial,sans-serif"><button type="button" id="cras-popup-close" aria-label="Close" style="float:right;border:0;background:transparent;font-size:20px;cursor:pointer">x</button><strong>Get 10% off</strong><p style="margin:8px 0;color:#555">Enter your email to receive updates and retention offers.</p><input id="cras-popup-email" type="email" placeholder="Email address" style="width:100%;padding:10px;margin-bottom:8px;border:1px solid #ccc;border-radius:4px"><input id="cras-popup-name" type="text" placeholder="Name (optional)" style="width:100%;padding:10px;margin-bottom:8px;border:1px solid #ccc;border-radius:4px"><small id="cras-popup-error" style="display:none;color:#d32f2f;margin-bottom:8px">Please enter a valid email.</small><button type="button" id="cras-popup-submit" style="width:100%;padding:10px;border:0;background:#2196F3;color:white;border-radius:4px;cursor:pointer">Send Offer</button></div>';document.body.appendChild(b);document.getElementById("cras-popup-close").onclick=function(){b.remove()};document.getElementById("cras-popup-submit").onclick=function(){var e=document.getElementById("cras-popup-email").value.trim(),n=document.getElementById("cras-popup-name").value.trim(),er=document.getElementById("cras-popup-error");if(!valid(e)){er.style.display="block";return}window.CRAS.identify({email:e,name:n,id:e});send("newsletter_signup");b.remove()}};
if(o.capture_email_popup)setTimeout(function(){window.CRAS.showEmailPopup()},5000);
document.addEventListener("click",function(e){var a=e.target.closest?e.target.closest('a,button,input[type="submit"]'):null;if(!a)return;var tx=(a.innerText||a.value||"").toLowerCase(),cl=(a.className||"").toString().toLowerCase();if(tx.indexOf("add to cart")>-1||cl.indexOf("add_to_cart")>-1)send("add_to_cart");else if(tx.indexOf("checkout")>-1||/checkout/i.test(a.href||""))send("checkout_click");else if(a.tagName==="A"&&a.hostname&&a.hostname!==location.hostname)send("external_link_click",{href:a.href,text:tx.slice(0,120)});else send("click",{text:tx.slice(0,120)})},{passive:true});
function scrollCheck(){var d=document.documentElement,m=Math.max(1,d.scrollHeight-innerHeight),p=Math.min(100,Math.round(scrollY/m*100));[25,50,75,90].forEach(function(x){if(p>=x&&!sm[x]){sm[x]=1;send("scroll_depth",{percent:x,title:title()})}})}
document.addEventListener("DOMContentLoaded",function(){send("pageview");if(o.track_pageviews){addEventListener("scroll",function(){clearTimeout(tm);tm=setTimeout(scrollCheck,250)},{passive:true});setTimeout(function(){if(!ars&&pageType()==="blog_article"){ars=1;send("article_read",{seconds:45,title:title()})}},45000)}});
addEventListener("beforeunload",function(){send("page_exit",{duration:Math.floor(performance.now()/1000),checkout:/checkout/i.test(location.href),title:title()})});
})();
</script>
HTML;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Tracking Code - CRAS</title>
    <link rel="stylesheet" href="../../assets/css/style.css">
</head>
<body data-theme="<?php echo $_COOKIE['theme'] ?? 'light'; ?>">
    <div class="dashboard">
        <aside class="sidebar">
            <div class="sidebar-brand">CRAS</div>
            <ul class="sidebar-menu">
                <li><a href="dashboard.php">Dashboard</a></li>
                <li class="active"><a href="websites.php">Websites</a></li>
                <li><a href="customers.php">Visitors</a></li>
                <li><a href="analytics.php">Analytics</a></li>
                <li><a href="logout.php">Logout</a></li>
            </ul>
        </aside>
        <main class="main-content">
            <h1>📋 Get Tracking Code</h1>
            
            <?php if (empty($websites)): ?>
                <p>No websites. Add one first in Websites page!</p>
            <?php else: ?>
                <div class="card">
                    <h2>Select Website</h2>
                    <select onchange="window.location='?id='+this.value">
                        <option value="">-- Select --</option>
                        <?php foreach ($websites as $site): ?>
                            <option value="<?php echo $site['id']; ?>" <?php echo $site['id'] == $websiteId ? 'selected':''; ?>>
                                <?php echo htmlspecialchars($site['website_name']); ?> (<?php echo $site['status']; ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <?php if ($trackingCode): ?>
                <div class="card">
                    <h2>Tracking Script for: <?php echo htmlspecialchars($websiteName); ?></h2>
                    <p>Paste this in your WordPress header.php before &lt;/head&gt;:</p>
                    <textarea id="trackingSnippet" readonly style="background:#f5f5f5;padding:15px;overflow:auto;font-size:12px;width:100%;min-height:360px;border:0;border-radius:6px;font-family:Consolas,monospace;"><?php echo htmlspecialchars($trackingSnippet); ?></textarea>
                    <button onclick="navigator.clipboard.writeText(document.getElementById('trackingSnippet').value);alert('Copied!')" class="btn btn-primary">Copy</button>
                </div>
                
                <div class="card">
                    <h2>Test</h2>
                    <form method="POST" action="../../tracking/test.php" target="_blank">
                        <input type="hidden" name="code" value="<?php echo $trackingCode; ?>">
                        <button type="submit" class="btn btn-success">Send Test Event</button>
                    </form>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </main>
    </div>
</body>
</html>
