# Imagem base oficial do PHP com CLI (ajuste para php-fpm/apache conforme necessidade)
FROM php:8.3-cli

# Diretório de trabalho da aplicação dentro do container
WORKDIR /app

# Instala dependências de sistema e extensões PHP comumente necessárias
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libzip-dev \
    && docker-php-ext-install zip pdo pdo_mysql \
    && rm -rf /var/lib/apt/lists/*

# Instala o Composer (copiando o binário da imagem oficial)
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Copia primeiro os arquivos de dependências para aproveitar o cache de camadas do Docker
COPY composer.json composer.lock* ./

# Instala as dependências de produção (sem pacotes de dev)
RUN composer install --prefer-dist --no-progress --no-interaction --no-dev --optimize-autoloader

# Copia o restante do código da aplicação
COPY . .

# Porta padrão exposta pela aplicação (ajuste conforme o framework/servidor utilizado)
EXPOSE 8000

# Comando padrão de execução (ajuste conforme o entrypoint real da aplicação)
CMD ["php", "-S", "0.0.0.0:8000", "-t", "public"]
