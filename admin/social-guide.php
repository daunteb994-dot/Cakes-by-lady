<?php
require '../includes/auth.php'; require_admin();
admin_head('Linking your social media'); ?>
<style>
.sg{max-width:760px}
.sg h2{margin-top:2.4rem;padding-top:.6rem;border-top:1px solid rgba(128,128,128,.3)}
.sg h3{margin:1.6rem 0 .4rem}
.sg ol,.sg ul{padding-left:1.3rem}.sg li{margin:.35rem 0}
.sg code{font-size:.88em;padding:.08em .35em;border-radius:4px;background:rgba(128,128,128,.16);word-break:break-all}
.sg-lead{font-size:1.06em}
.sg-toc{padding:1rem 1.2rem;border:1px solid rgba(128,128,128,.3);border-radius:10px;margin:1.2rem 0}
.sg-toc ol{margin:.4rem 0 0}
.sg-perms{columns:2;column-gap:1.5rem}
.sg-note{padding:.8rem 1rem;border-left:3px solid currentColor;background:rgba(128,128,128,.1);border-radius:0 8px 8px 0;font-size:.95em}
.sg-faq dt{font-weight:600;margin-top:1rem}.sg-faq dd{margin:.2rem 0 0}
@media (max-width:520px){.sg-perms{columns:1}}
</style>
<p><a href="social.php">&larr; Back to Social media</a></p>
<h1>Linking your social media</h1>
<div class="sg">
<p class="sg-lead">This guide links your social media to the website, so new photos, products and posts can go out to Facebook and Instagram (and, optionally, TikTok, X and LinkedIn) at the same time. It takes about 20 minutes, once. You'll need to be signed in to the Facebook account that manages your business Page.</p>

<nav class="sg-toc"><strong>On this page</strong>
<ol><li><a href="#links">Add your profile links</a></li><li><a href="#meta">Connect Facebook &amp; Instagram</a></li><li><a href="#others">TikTok, X, LinkedIn and others</a></li><li><a href="#using">Posting from the website</a></li><li><a href="#help">If something goes wrong</a></li></ol></nav>

<h2 id="links">1. Add your profile links</h2>
<p>These are the icons in the website footer that take visitors to your pages.</p>
<ol>
<li>Open your profile in the app or on the web.</li>
<li>Tap <strong>Share profile</strong> &gt; <strong>Copy link</strong>, or copy the address from the browser bar. It should start with <code>https://</code>, for example <code>https://www.instagram.com/yourname/</code>.</li>
<li>Paste it into <strong>Your profile links</strong> on the <a href="social.php">Social media</a> page and press <strong>Save links</strong>.</li>
</ol>
<p>That's all this step needs. The rest of the guide is only for posting automatically.</p>

<h2 id="meta">2. Connect Facebook &amp; Instagram (free)</h2>
<p>The website posts through Meta's official system, using a small private "app" that only you can use. Nobody else sees it.</p>

<h3>Step 1: Get your accounts ready</h3>
<ul>
<li>You need a <strong>Facebook Page</strong> for the business (not just a personal profile), and you must be an admin of it.</li>
<li>For Instagram: in the Instagram app go to <strong>Settings &gt; Account type and tools &gt; Switch to professional account</strong> and choose <strong>Business</strong> or <strong>Creator</strong>.</li>
<li>Link Instagram to the Page: on Facebook open your Page &gt; <strong>Settings</strong> &gt; <strong>Linked accounts</strong> &gt; <strong>Instagram</strong> &gt; <strong>Connect</strong> (or do it in Meta Business Suite &gt; Settings &gt; Instagram accounts).</li>
</ul>

<h3>Step 2: Make your private app</h3>
<ol>
<li>Go to <a href="https://developers.facebook.com/apps" target="_blank" rel="noopener">developers.facebook.com/apps</a> and sign in with Facebook. If asked, register as a developer (free; it may ask to confirm your phone number).</li>
<li>Press <strong>Create app</strong>. Name it something like <em>Cakes by Lady website</em> and add your email.</li>
<li>When asked what the app is for, pick the options about <strong>managing everything on your Page</strong> and <strong>Instagram content</strong>. If you're asked for an app type instead, pick <strong>Business</strong>.</li>
<li>Finish creating the app. Open <strong>App settings &gt; Basic</strong> and note the <strong>App ID</strong> and <strong>App Secret</strong> (press Show). Keep the App Secret private, like a password.</li>
<li>On the same page, add a <strong>Privacy policy URL</strong> (your website's privacy or terms page is fine), then switch the app from <strong>Development</strong> to <strong>Live</strong> at the top of the page. Posts made by an app that's still in Development may only be visible to you.</li>
</ol>

<h3>Step 3: Get an access token</h3>
<ol>
<li>Open the <a href="https://developers.facebook.com/tools/explorer/" target="_blank" rel="noopener">Graph API Explorer</a>.</li>
<li>On the right, choose your new app under <strong>Meta App</strong>, and <strong>User Token</strong> under User or Page.</li>
<li>Under <strong>Permissions</strong>, add all of these:
<ul class="sg-perms"><li><code>pages_show_list</code></li><li><code>pages_read_engagement</code></li><li><code>pages_manage_posts</code></li><li><code>instagram_basic</code></li><li><code>instagram_content_publish</code></li><li><code>business_management</code></li></ul></li>
<li>Press <strong>Generate Access Token</strong>. In the Facebook window that opens, choose <strong>your business Page</strong> and <strong>your Instagram account</strong> when asked, and allow everything.</li>
<li>Copy the long token that appears in the <strong>Access Token</strong> box.</li>
</ol>

<h3>Step 4: Paste it into the website</h3>
<ol>
<li>Open the <a href="social.php">Social media</a> page in this admin.</li>
<li>Under <strong>Connect Facebook &amp; Instagram</strong>, paste the <strong>App ID</strong>, <strong>App Secret</strong> and the <strong>access token</strong>, then press <strong>Connect</strong>.</li>
<li>If you manage more than one Page, choose the one for this business.</li>
<li>Press <strong>Test connection</strong>. You should see ticks for Facebook and Instagram.</li>
</ol>
<p class="sg-note">The website swaps your token for one that doesn't expire, and only keeps the Page's own token. Your App Secret and Facebook password are never saved. The connection keeps working until you change your Facebook password, remove the app, or lose admin access to the Page. If that happens, just repeat steps 3 and 4.</p>

<h2 id="others">3. TikTok, X, LinkedIn and others (optional)</h2>
<p>These platforms make direct posting hard for small businesses (TikTok needs an approved app, X charges for its API). The easy way is a free automation tool that receives each post from the website and passes it on.</p>
<ol>
<li>Make a free account at <a href="https://www.make.com" target="_blank" rel="noopener">make.com</a> (Zapier and Pipedream work the same way).</li>
<li>Create a new <strong>Scenario</strong>. For the first step choose <strong>Webhooks &gt; Custom webhook</strong>, press <strong>Add</strong>, and copy the address it gives you (it starts with <code>https://hook.</code>).</li>
<li>Paste it into <strong>Automation webhook</strong> on the <a href="social.php">Social media</a> page and press <strong>Save settings</strong>.</li>
<li>Use <strong>Post now</strong> to send a test post, so Make learns what the website sends. Each post includes <code>caption</code> (ready-made text with link and hashtags), <code>title</code>, <code>text</code>, <code>link</code> and <code>image_url</code>.</li>
<li>Back in Make, add the next step for each platform you want, such as <strong>LinkedIn &gt; Create a post</strong> or <strong>X &gt; Create a post</strong>, sign in when asked, and map <code>caption</code> into the text and <code>image_url</code> into the photo. Turn the scenario <strong>on</strong>.</li>
</ol>
<p class="sg-note">If a platform isn't offered in your automation tool, post to it by hand. The website still posts everywhere else.</p>

<h2 id="using">4. Posting from the website</h2>
<ul>
<li><strong>Automatically:</strong> when you add a gallery photo, a shop product or an event in this admin, the <strong>Also post this to social media</strong> box is ticked for you, so it goes out as soon as you save. Untick it to keep one item off social media. Change the defaults under <strong>Posting settings</strong>.</li>
<li><strong>Whenever you like:</strong> use <strong>Post now</strong> on the Social media page for offers, news or anything else. Instagram always needs a photo (JPG or PNG).</li>
<li><strong>Hashtags:</strong> anything in <strong>Hashtags added to every post</strong> is added to the end of every post.</li>
<li><strong>Check what happened:</strong> <strong>Recent posts</strong> shows each post, where it went, and a link to it.</li>
</ul>

<h2 id="help">5. If something goes wrong</h2>
<dl class="sg-faq">
<dt>"The connection has expired"</dt><dd>You changed your Facebook password or removed the app. Repeat steps 3 and 4 of part 2.</dd>
<dt>"No Facebook Pages came back"</dt><dd>When the Facebook window opened in step 3, the Page wasn't ticked. Generate the token again and tick your Page and Instagram account.</dd>
<dt>Facebook works but Instagram says not connected</dt><dd>Instagram isn't a professional account, or isn't linked to the Page yet (part 2, step 1). Link it, then connect again.</dd>
<dt>"Instagram posts need a photo"</dt><dd>Instagram doesn't allow text-only posts. Add a photo and post again with <strong>Post now</strong>.</dd>
<dt>Instagram can't process the photo</dt><dd>Use a JPG under 8 MB that isn't extremely tall or wide. WebP photos work on Facebook but not Instagram.</dd>
<dt>My posts don't show for other people</dt><dd>The app is still in Development mode. Switch it to Live (part 2, step 2, point 5).</dd>
<dt>"Permission" or "(#200)" errors</dt><dd>One of the permissions in step 3 was missed. Generate a new token with all six and connect again.</dd>
</dl>
</div>

<p><a class="btn" href="social.php">Go to Social media</a></p>
<?php admin_foot();
