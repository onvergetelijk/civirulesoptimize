<?php

/**
 * Bootstrap for the test suite.
 *
 * The tests run end-to-end against the site that is already configured here,
 * inside a transaction that is rolled back afterwards — see FixerTest for why.
 * So this only has to boot CiviCRM's class loader.
 */

ini_set('memory_limit', '2G');

// --level=full, not the usual --level=classloader. The cost model reads a
// condition's source through reflection, which needs the class to be loadable —
// and the classes live in CiviRules, whose autoloader is only registered once
// the container is built. With a shallower boot every condition looks free and
// the ordering checks quietly find nothing.
eval(cv('php:boot --level=full', 'phpcode'));

// Autoload this extension's own classes, and any PHPUnit helpers beside the tests.
//
// `cv php:boot --level=classloader` gives us CiviCRM's autoloader, not the ones
// extensions register when the container is built — so without this the tests
// boot fine and then cannot find a single class of the extension under test.
$extensionRoot = dirname(__DIR__, 2);
$loader = new \Composer\Autoload\ClassLoader();
$loader->add('CRM_', $extensionRoot);
$loader->addPsr4('Civi\\', $extensionRoot . '/Civi');
$loader->add('CRM_', __DIR__);
$loader->add('Civi\\', __DIR__);
$loader->register();

/**
 * Call the "cv" command.
 *
 * @param string $cmd
 *   The rest of the command to send.
 * @param string $decode
 *   Ex: 'json' or 'phpcode'.
 *
 * @return string
 *   Response output (if the command executed normally).
 *
 * @throws \RuntimeException
 *   If the command terminates abnormally.
 */
function cv($cmd, $decode = 'json') {
  $cmd = 'cv ' . $cmd;
  $descriptorSpec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => STDERR];
  $oldOutput = getenv('CV_OUTPUT');
  putenv('CV_OUTPUT=json');
  // Run cv from the working directory, not from this file's directory: cv finds
  // civicrm.settings.php by walking up from where it starts, and an extension
  // living outside the docroot (a symlinked or shared extension tree) has
  // nothing to find above it. So run the suite from the site's web root:
  //   cd /path/to/web && phpunit9 --configuration /path/to/ext/phpunit.xml.dist
  $process = proc_open($cmd, $descriptorSpec, $pipes, getcwd());
  putenv("CV_OUTPUT=$oldOutput");
  fclose($pipes[0]);
  $result = stream_get_contents($pipes[1]);
  fclose($pipes[1]);
  if (proc_close($process) !== 0) {
    throw new RuntimeException("Command failed ($cmd):\n$result");
  }
  switch ($decode) {
    case 'raw':
      return $result;

    case 'phpcode':
      // If the last output is /*PHPCODE*/, then we managed to complete execution.
      if (substr(trim($result), 0, 12) !== '/*BEGINPHP*/' || substr(trim($result), -10) !== '/*ENDPHP*/') {
        throw new \RuntimeException("Command failed ($cmd):\n$result");
      }
      return $result;

    case 'json':
      return json_decode($result, 1);

    default:
      throw new RuntimeException("Bad decoder format ($decode)");
  }
}
