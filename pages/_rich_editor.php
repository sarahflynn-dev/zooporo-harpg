<?php
// Rich text editor (static/js/rich-editor.js). Set $editorName (the field), $editorLabel and
// $editorValue (HTML from sanitize_literature) before including. Without JavaScript it is a plain textarea.
// Clean the posted value with sanitize_literature() before saving.
?>
<div class="rich-editor" data-rich-editor>
	<div class="rich-toolbar" role="toolbar" aria-label="Formatting" hidden>
		<button type="button" data-cmd="formatBlock" data-value="p" title="Paragraph">¶</button>
		<button type="button" data-cmd="formatBlock" data-value="h2" title="Heading">H2</button>
		<button type="button" data-cmd="formatBlock" data-value="h3" title="Subheading">H3</button>
		<span class="sep"></span>
		<button type="button" data-cmd="bold" title="Bold (Ctrl+B)"><b>B</b></button>
		<button type="button" data-cmd="italic" title="Italic (Ctrl+I)"><i>I</i></button>
		<button type="button" data-cmd="underline" title="Underline (Ctrl+U)"><u>U</u></button>
		<button type="button" data-cmd="strikeThrough" title="Strikethrough"><s>S</s></button>
		<span class="sep"></span>
		<button type="button" data-cmd="insertUnorderedList" title="Bulleted list">• List</button>
		<button type="button" data-cmd="insertOrderedList" title="Numbered list">1. List</button>
		<button type="button" data-cmd="formatBlock" data-value="blockquote" title="Quote">“ ”</button>
		<button type="button" data-cmd="insertHorizontalRule" title="Divider">—</button>
		<span class="sep"></span>
		<button type="button" data-cmd="createLink" title="Link">Link</button>
		<button type="button" data-cmd="unlink" title="Remove link">Unlink</button>
		<button type="button" data-cmd="removeFormat" title="Clear formatting">Clear</button>
		<span class="sep"></span>
		<button type="button" data-cmd="undo" title="Undo (Ctrl+Z)">↶</button>
		<button type="button" data-cmd="redo" title="Redo (Ctrl+Y)">↷</button>
	</div>
	<div class="rich-area literature" contenteditable="true" role="textbox" aria-multiline="true" aria-label="<?= e($editorLabel) ?>" hidden></div>
	<textarea class="form-control" id="<?= $editorName ?>" name="<?= $editorName ?>" rows="14"><?= e($editorValue ?? '') ?></textarea>
</div>
