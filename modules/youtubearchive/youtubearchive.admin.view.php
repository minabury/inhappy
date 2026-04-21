<?php
class youtubearchiveAdminView extends youtubearchive
{
    public function init()
    {
        $this->setTemplatePath($this->module_path . 'tpl');
    }

    public function dispYoutubearchiveAdminConfig()
    {
        $oModel = getModel('youtubearchive');
        Context::set('config', $oModel->getConfig());
        $this->setTemplateFile('config');
    }
}
