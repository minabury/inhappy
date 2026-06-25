<?php
class youtubearchiveInstall extends youtubearchive
{
    public function moduleInstall()
    {
        return $this->_createTable();
    }
}
