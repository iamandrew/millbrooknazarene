<?php

namespace Concrete\Package\MillbrookLinks\Controller\SinglePage;

use Concrete\Core\Page\Controller\PageController;

class Tools extends PageController
{
    public function view()
    {
        $this->redirect('/tools/links');
    }
}
