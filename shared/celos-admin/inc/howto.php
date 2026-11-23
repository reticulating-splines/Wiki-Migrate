<?php
/**
 * A short how-to, written for someone who knows PmWiki.
 *
 * @package celos-admin
 */

namespace CELOS\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Render the how-to screen.
 */
function render_howto() {
	$mac = isset( $_SERVER['HTTP_USER_AGENT'] ) && preg_match( '/Mac|iPhone|iPad/', sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) );
	$mod = $mac ? '⌘' : 'Ctrl+';
	?>
	<div class="wrap celos-screen celos-howto">
		<h1><?php esc_html_e( 'How to edit this site', 'celos-admin' ); ?></h1>
		<p class="celos-lede"><?php esc_html_e( 'The short version: find the page, change it, press "Save changes". Everything you save can be undone.', 'celos-admin' ); ?></p>

		<div class="celos-howto-grid">
			<section class="celos-card">
				<h2><?php esc_html_e( 'Change a page', 'celos-admin' ); ?></h2>
				<ol>
					<li><?php esc_html_e( 'On the site, click "Edit this page" at the bottom right. Or, on the Home screen, start typing the page name under "Find a page to edit".', 'celos-admin' ); ?></li>
					<li><?php esc_html_e( 'Click into the text and type, just like a letter. Press Enter for a new paragraph.', 'celos-admin' ); ?></li>
					<li><?php esc_html_e( 'Press "Save changes" at the top right. The page on the site changes straight away.', 'celos-admin' ); ?></li>
				</ol>
				<p><?php esc_html_e( 'Adding ?action=edit to the end of a page address still works, as it did on the wiki.', 'celos-admin' ); ?></p>
			</section>

			<section class="celos-card">
				<h2><?php esc_html_e( 'Add a new page', 'celos-admin' ); ?></h2>
				<ol>
					<li><?php esc_html_e( 'Go to Pages and open the folder it belongs in, then click "Add page inside". Or click "Add a page" on Home.', 'celos-admin' ); ?></li>
					<li><?php esc_html_e( 'Type the title at the top, then the text below it.', 'celos-admin' ); ?></li>
					<li><?php esc_html_e( 'Check the folder line under the title ("In folder: …"). Use "Move to another folder" to change it.', 'celos-admin' ); ?></li>
					<li><?php esc_html_e( 'Press "Publish" to put it on the site. Press "Save draft" to keep it private for now.', 'celos-admin' ); ?></li>
				</ol>
			</section>

			<section class="celos-card">
				<h2><?php esc_html_e( 'Photos and files', 'celos-admin' ); ?></h2>
				<ul>
					<li><?php esc_html_e( 'Drag a photo from your computer straight onto the page where you want it.', 'celos-admin' ); ?></li>
					<li><?php esc_html_e( 'Or press the + button, choose "Image", then "Upload" or "Media Library" (photos already on the site).', 'celos-admin' ); ?></li>
					<li><?php esc_html_e( 'Type a caption under the photo, and a short description in "Alternative text" for people who can\'t see it.', 'celos-admin' ); ?></li>
					<li><?php esc_html_e( 'For a PDF, upload it under Photos & files, then link to it like any page.', 'celos-admin' ); ?></li>
				</ul>
			</section>

			<section class="celos-card">
				<h2><?php esc_html_e( 'Ready-made pieces', 'celos-admin' ); ?></h2>
				<p><?php esc_html_e( 'Press the + button at the top left and choose "Patterns", then "CELOS". There is a letter, a dated diary entry with a photo, and a photo with a caption. Click one to drop it into the page, then type over the sample words.', 'celos-admin' ); ?></p>
				<p><?php esc_html_e( 'The Letter, Announcement and Document boxes are under the + button too.', 'celos-admin' ); ?></p>
			</section>

			<section class="celos-card">
				<h2><?php esc_html_e( 'Made a mistake?', 'celos-admin' ); ?></h2>
				<ul>
					<?php /* translators: %s: modifier key, e.g. "Ctrl+" or "⌘". */ ?>
					<li><?php echo esc_html( sprintf( __( 'While editing: press %sZ to undo, as many times as you need.', 'celos-admin' ), $mod ) ); ?></li>
					<li><?php esc_html_e( 'After saving: on Home, "Undo last change" opens the page as it was before. Press "Restore This Revision" to put it back.', 'celos-admin' ); ?></li>
					<li><?php esc_html_e( 'Every save is kept, like the wiki\'s page history. "History" on the site shows what changed and who changed it.', 'celos-admin' ); ?></li>
				</ul>
			</section>

			<section class="celos-card">
				<h2><?php esc_html_e( 'Coming from PmWiki', 'celos-admin' ); ?></h2>
				<table class="celos-cheat">
					<thead><tr><th scope="col"><?php esc_html_e( 'On the wiki you typed', 'celos-admin' ); ?></th><th scope="col"><?php esc_html_e( 'Here you…', 'celos-admin' ); ?></th></tr></thead>
					<tbody>
						<tr><td><code>!! Heading</code></td><td><?php esc_html_e( 'type the same: !! then a space turns the line into a heading (!!! for a smaller one)', 'celos-admin' ); ?></td></tr>
						<tr><td><code>* item</code></td><td><?php esc_html_e( 'type the same: * then a space starts a bulleted list', 'celos-admin' ); ?></td></tr>
						<tr><td><code># item</code></td><td><?php esc_html_e( 'type 1. then a space for a numbered list', 'celos-admin' ); ?></td></tr>
						<tr><td><code>----</code></td><td><?php esc_html_e( 'type --- and press Enter for a dividing line', 'celos-admin' ); ?></td></tr>
						<tr><td><code>'''bold'''</code></td><td><?php /* translators: %s: modifier key. */ echo esc_html( sprintf( __( 'select the words and press %sB (or the B button)', 'celos-admin' ), $mod ) ); ?></td></tr>
						<tr><td><code>''italic''</code></td><td><?php /* translators: %s: modifier key. */ echo esc_html( sprintf( __( 'select the words and press %sI', 'celos-admin' ), $mod ) ); ?></td></tr>
						<tr><td><code>[[Page name]]</code></td><td><?php esc_html_e( 'type [[ and the start of the page name, then pick it from the list', 'celos-admin' ); ?></td></tr>
						<tr><td><code>[[https://… | text]]</code></td><td><?php /* translators: %s: modifier key. */ echo esc_html( sprintf( __( 'select the text, press %sK and paste the address', 'celos-admin' ), $mod ) ); ?></td></tr>
						<tr><td><code>Group.Page</code></td><td><?php esc_html_e( 'folders: a page inside another page. See "In folder:" under each title', 'celos-admin' ); ?></td></tr>
						<tr><td><code>(:include …:)</code></td><td><?php esc_html_e( 'the "Include page" block (+ button, search "include")', 'celos-admin' ); ?></td></tr>
						<tr><td><?php esc_html_e( 'Recent Changes', 'celos-admin' ); ?></td><td><?php esc_html_e( 'Home › "Recent changes (whole site)"', 'celos-admin' ); ?></td></tr>
					</tbody>
				</table>
			</section>
		</div>

		<p class="celos-mode-note">
			<?php esc_html_e( 'Prefer more tools? The "Simple mode" switch in the bar at the top shows the full WordPress admin, and switches back just as easily.', 'celos-admin' ); ?>
		</p>
	</div>
	<?php
}
