<?php
$x = "    <?xml version=\"1.0\"?><a/>";
var_dump(simplexml_load_string($x));
var_dump(simplexml_load_string(trim($x)));
