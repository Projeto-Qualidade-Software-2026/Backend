<?php

namespace Tests\Unit;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

// Regras de arquitetura do backend, verificadas lendo o código de app/.
// Falham quando alguém quebra uma convenção, mesmo que o código "funcione".
class ArquiteturaTest extends TestCase
{
    private static function raiz(): string
    {
        return dirname(__DIR__, 2);
    }

    /** @return array<string, string> caminho relativo => conteúdo */
    private static function arquivosPhp(string $pasta): array
    {
        $arquivos = [];
        $iterador = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::raiz()."/{$pasta}"));
        foreach ($iterador as $arquivo) {
            if ($arquivo->isFile() && $arquivo->getExtension() === 'php') {
                $relativo = str_replace('\\', '/', substr($arquivo->getPathname(), strlen(self::raiz()) + 1));
                $arquivos[$relativo] = file_get_contents($arquivo->getPathname());
            }
        }
        ksort($arquivos);

        return $arquivos;
    }

    /** @return list<class-string> */
    private static function classesEm(string $pasta, string $namespace): array
    {
        $classes = [];
        foreach (glob(self::raiz()."/{$pasta}/*.php") as $arquivo) {
            $classes[] = $namespace.'\\'.basename($arquivo, '.php');
        }

        return $classes;
    }

    public function test_controllers_da_api_seguem_a_convencao(): void
    {
        $controllers = self::classesEm('app/Http/Controllers/Api', 'App\\Http\\Controllers\\Api');
        $this->assertNotEmpty($controllers);

        foreach ($controllers as $classe) {
            $this->assertTrue(class_exists($classe), "{$classe} não carrega pelo autoload (namespace ou nome do arquivo errado).");
            $this->assertStringEndsWith('Controller', $classe);
            $this->assertTrue(is_subclass_of($classe, Controller::class), "{$classe} deve estender App\\Http\\Controllers\\Controller.");
        }
    }

    public function test_models_estendem_o_eloquent_e_declaram_fillable(): void
    {
        $models = self::classesEm('app/Models', 'App\\Models');
        $this->assertNotEmpty($models);

        foreach ($models as $classe) {
            $this->assertTrue(class_exists($classe), "{$classe} não carrega pelo autoload.");
            $this->assertTrue(is_subclass_of($classe, Model::class), "{$classe} deve estender Eloquent Model.");

            // Sem $fillable (ou $guarded) o model fica aberto a mass assignment.
            $padroes = (new ReflectionClass($classe))->getDefaultProperties();
            $this->assertNotEmpty($padroes['fillable'] ?? [], "{$classe} precisa declarar \$fillable.");
        }
    }

    public function test_models_e_services_nao_dependem_da_camada_http(): void
    {
        $proibidos = ['Illuminate\\Http\\Request', 'App\\Http\\', 'request(', 'response('];

        foreach (['app/Models', 'app/Services'] as $camada) {
            foreach (self::arquivosPhp($camada) as $arquivo => $codigo) {
                foreach ($proibidos as $dependencia) {
                    $this->assertStringNotContainsString($dependencia, $codigo, "{$arquivo} não pode usar {$dependencia}: regra de negócio não conhece HTTP.");
                }
            }
        }
    }

    public function test_sem_funcoes_de_debug_esquecidas(): void
    {
        $padrao = '/(?<![\w>:$])(dd|dump|var_dump|print_r|ray|die|exit)\s*\(/';

        foreach (array_merge(self::arquivosPhp('app'), self::arquivosPhp('routes')) as $arquivo => $codigo) {
            $this->assertDoesNotMatchRegularExpression($padrao, $codigo, "Função de debug esquecida em {$arquivo}.");
        }
    }

    public function test_env_so_e_lido_dentro_de_config(): void
    {
        // Fora de config/, env() retorna null depois de "php artisan config:cache" (produção).
        foreach (array_merge(self::arquivosPhp('app'), self::arquivosPhp('routes')) as $arquivo => $codigo) {
            $this->assertDoesNotMatchRegularExpression('/(?<![\w>:$])env\s*\(/', $codigo, "{$arquivo} usa env(); use config().");
        }
    }

    public function test_nenhuma_chave_secreta_no_codigo(): void
    {
        $padrao = '/(sk-ant-[A-Za-z0-9_-]{10,}|AKIA[0-9A-Z]{16}|-----BEGIN [A-Z ]*PRIVATE KEY-----)/';

        foreach (array_merge(self::arquivosPhp('app'), self::arquivosPhp('config'), self::arquivosPhp('routes')) as $arquivo => $codigo) {
            $this->assertDoesNotMatchRegularExpression($padrao, $codigo, "Possível segredo commitado em {$arquivo}.");
        }
    }

    public function test_rotas_da_api_apontam_para_metodos_que_existem(): void
    {
        $rotas = file_get_contents(self::raiz().'/routes/api.php');
        preg_match_all('/\[(\w+)::class,\s*\'(\w+)\'\]/', $rotas, $acoes, PREG_SET_ORDER);
        $this->assertNotEmpty($acoes);

        foreach ($acoes as [, $controller, $metodo]) {
            $classe = "App\\Http\\Controllers\\Api\\{$controller}";
            $this->assertTrue(method_exists($classe, $metodo), "routes/api.php aponta para {$controller}@{$metodo}, que não existe.");
        }
    }
}
