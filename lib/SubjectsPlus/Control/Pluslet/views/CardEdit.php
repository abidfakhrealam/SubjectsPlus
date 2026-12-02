<form class="pure-form pure-form-stacked" id="cardEditForm">

    <?php echo \SubjectsPlus\Core\Editor::render( 'cardEditor', (string) ( $this->_body ?? '' ), 'image', array( 'id' => 'cardEditor-' . uniqid(), 'label' => 'Card image' ) ); ?>
    <label for="card-teaser">Teaser</label> <textarea id="card-teaser" name="Card-extra-teaser" style="width:95%;"><?php echo htmlspecialchars((string) (($this->_extra['teaser'] ?? '')), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></textarea>
    <label for="card-linkText">Link Text</label> <input id="card-linkText" type="text" name="Card-extra-linkText" value="<?php echo htmlspecialchars((string) (($this->_extra['linkText'] ?? '')), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>" style="width:95%;" />
    <label for="card-url">URL Address</label> <input id="card-url" type="url" name="Card-extra-url" value="<?php echo htmlspecialchars((string) (($this->_extra['url'] ?? '')), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>" style="width:95%;" />
</form>
