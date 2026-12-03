<?php
/**
 *   @file TitleFactory.php
 *   @brief
 *
 *   @author Jamie Little (little9)
 *   @date Feb 2016
 *   @todo
 */


namespace SubjectsPlus\Control\AzRecord;


#[\AllowDynamicProperties] // PHP 8.2+ compatibility
class TitleFactory
{
    public static function create($title) {
        $my_title = new Title();
        $my_title->setTitleId($title['title_id'] ?? null);
        $my_title->setPre($title['pre'] ?? null);
        $my_title->setTitle($title['title'] ?? null);
        $my_title->setAlternateTitle($title['alternate_title'] ?? null);
        $my_title->setDescription($title['description'] ?? null);
        $my_title->setLastModifiedBy($title['last_modified_by'] ?? null);
        $my_title->setLastModified($title['last_modified'] ?? null);
        $my_title->setSubjects($title['subjects'] ?? array());
        return $my_title;

    }
}