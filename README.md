# PR0104 · Despliegue de un servicio de directorio OpenLDAP

**Módulo:** Despliegue de Aplicaciones Web (DAW2)
**Alumnas:** Mia Kaori Carrera Salcedo y Nataly Paulino
**Dominio:** `daw2.com` → base `dc=daw2,dc=com`

---

## Índice

1. [Descripción y arquitectura](#1-descripción-y-arquitectura)
2. [Instalación y configuración del servidor OpenLDAP](#2-instalación-y-configuración-del-servidor-openldap)
3. [Estructura del directorio](#3-estructura-del-directorio)
4. [Ficheros LDIF y carga de datos](#4-ficheros-ldif-y-carga-de-datos)
5. [Configuración del cliente](#5-configuración-del-cliente)
6. [Comprobación del login centralizado](#6-comprobación-del-login-centralizado)
7. [XAMPP y aplicación web](#7-xampp-y-aplicación-web)
8. [Scripts de automatización](#8-scripts-de-automatización)
9. [Ventajas e inconvenientes](#9-ventajas-e-inconvenientes)
10. [Estructura del repositorio](#10-estructura-del-repositorio)

---

## 1. Descripción y arquitectura

El objetivo de la práctica es centralizar la autenticación de usuarios con **OpenLDAP**. Un servidor guarda los usuarios y grupos, y un cliente los usa tanto para iniciar sesión en Linux como desde una aplicación web en PHP.

Se usan dos máquinas virtuales Ubuntu Server en VirtualBox:

| Máquina | Hostname | Rol | IP (sólo anfitrión) |
|---|---|---|---|
| ubuntu2 | `ubuntu2` | Servidor OpenLDAP (`slapd`) | `192.168.0.10/24` |
| ubuntu2 cliente | `xampp` | Cliente LDAP + XAMPP | `192.168.0.11/24` |

Cada VM tiene dos adaptadores de red:

- **Adaptador 1 – NAT** (`enp0s3`, DHCP): salida a Internet para instalar paquetes.
- **Adaptador 2 – Sólo anfitrión** (`enp0s8`, IP fija): comunicación entre las VMs y con Windows (`192.168.0.1`).

```mermaid
graph LR
  win["Windows (anfitrión)<br/>192.168.0.1"]
  srv["ubuntu2<br/>192.168.0.10<br/>slapd"]
  cli["xampp<br/>192.168.0.11<br/>nslcd + XAMPP"]
  win --- srv
  win --- cli
  cli -- "ldap://192.168.0.10 (puerto 389)" --> srv
```

Configuración de red del servidor (`/etc/netplan/00-installer-config.yaml`). En el cliente es igual, pero con `192.168.0.11/24`:

```yaml
network:
  version: 2
  ethernets:
    enp0s3:
      dhcp4: true
    enp0s8:
      dhcp4: false
      addresses: [192.168.0.10/24]
```

```bash
sudo chmod 600 /etc/netplan/00-installer-config.yaml
sudo netplan apply
ip a
ping -c 3 192.168.0.11
```

---

## 2. Instalación y configuración del servidor OpenLDAP

En la máquina `ubuntu2`:

```bash
sudo apt update
sudo apt install -y slapd ldap-utils
sudo dpkg-reconfigure slapd
```

Respuestas de `dpkg-reconfigure slapd`:

| Pregunta | Respuesta |
|---|---|
| Omit OpenLDAP server configuration? | No |
| DNS domain name | `daw2.com` |
| Organization name | `daw2` |
| Administrator password | (contraseña del admin) |
| Remove the database when slapd is purged? | No |
| Move old database? | Yes |

![dpkg-reconfigure slapd](/imagenes/01-dpkg-reconfigure.png)

Con esto se crea la raíz del árbol, `dc=daw2,dc=com`, y el administrador del directorio, `cn=admin,dc=daw2,dc=com`. El admin se identifica con `cn` y no con `uid` porque no es un usuario de Linux, sino una entrada propia de LDAP con permisos de escritura sobre el directorio.

```bash
sudo slapcat
```

![slapcat inicial](/imagenes/02-slapcat-inicial.png)

---

## 3. Estructura del directorio

El directorio tiene **2 unidades organizativas**, **2 grupos** (`posixGroup`) y **3 usuarios** (`posixAccount` + `inetOrgPerson`):

```mermaid
graph TD
  com["dc=com"] --> daw2["dc=daw2"]
  daw2 --> admin["cn=admin"]
  daw2 --> prof["ou=profesores"]
  daw2 --> alum["ou=alumnos"]
  prof --> daaw["cn=daaw<br/>gid 10000"]
  prof --> diego["uid=diegolopez<br/>uid 10001"]
  alum --> grp["cn=alumnosdaw<br/>gid 10001"]
  alum --> mia["uid=miacarrera<br/>uid 10002"]
  alum --> nataly["uid=natalypaulino<br/>uid 10003"]
```

| Usuario | Nombre | OU | uidNumber | gidNumber (grupo) |
|---|---|---|---|---|
| `diegolopez` | Diego López | profesores | 10001 | 10000 (`daaw`) |
| `miacarrera` | Mia Kaori Carrera Salcedo | alumnos | 10002 | 10001 (`alumnosdaw`) |
| `natalypaulino` | Nataly Paulino | alumnos | 10003 | 10001 (`alumnosdaw`) |

Los `uidNumber` empiezan en **10001** para no chocar con el usuario local de Ubuntu (`alumno`, uid 1000). Si coincidieran, en el cliente se pisarían los dos usuarios.

---

## 4. Ficheros LDIF y carga de datos

Los ficheros están en la carpeta [`ldif/`](ldif/). En el servidor se guardaron en `/etc/ldap/schema`.

| Fichero | Contenido |
|---|---|
| [`ou.ldif`](ldif/ou.ldif) | Las OU `profesores` y `alumnos` |
| [`gr.ldif`](ldif/gr.ldif) | Los grupos `daaw` y `alumnosdaw` |
| [`usr.ldif`](ldif/usr.ldif) | Los tres usuarios |

### Carga

El orden importa: primero las OU, luego los grupos y por último los usuarios, porque no se puede crear una entrada dentro de una OU que todavía no existe.

```bash
cd /etc/ldap/schema
sudo ldapadd -x -D cn=admin,dc=daw2,dc=com -W -f ou.ldif
sudo ldapadd -x -D cn=admin,dc=daw2,dc=com -W -f gr.ldif
sudo ldapadd -x -D cn=admin,dc=daw2,dc=com -W -f usr.ldif
```

- `-x` → autenticación simple (usuario y contraseña)
- `-D cn=admin,dc=daw2,dc=com` → usuario con el que nos identificamos (*bind DN*). Solo el admin puede escribir en el directorio
- `-W` → pide la contraseña del admin
- `-f` → fichero que se carga

![Carga de los LDIF con ldapadd](/imagenes/03-ldapadd.png)

### Contraseñas con hash

Los LDIF **no llevan contraseña**, para no dejarla en texto plano en el fichero. Después de cargar los usuarios, se asigna a cada uno con `ldappasswd`, que la guarda ya cifrada (SSHA):

```bash
sudo ldappasswd -x -D cn=admin,dc=daw2,dc=com -W -S uid=diegolopez,ou=profesores,dc=daw2,dc=com
sudo ldappasswd -x -D cn=admin,dc=daw2,dc=com -W -S uid=miacarrera,ou=alumnos,dc=daw2,dc=com
sudo ldappasswd -x -D cn=admin,dc=daw2,dc=com -W -S uid=natalypaulino,ou=alumnos,dc=daw2,dc=com
```

`-S` pide la contraseña nueva del usuario y `-W` la del admin.

![Contraseñas con ldappasswd](/imagenes/04-ldappasswd.png)

### Comprobación

```bash
sudo ldapsearch -xLLL -b "dc=daw2,dc=com" dn
sudo slapcat | grep userPassword
ldapwhoami -x -D uid=miacarrera,ou=alumnos,dc=daw2,dc=com -W
```

- El primero muestra el árbol completo.
- El segundo muestra que las contraseñas están guardadas con hash (`userPassword:: e1NTSEF9...`).
- El tercero valida el usuario con su contraseña y devuelve su DN.

![Árbol con ldapsearch](/imagenes/05-arbol-ldapsearch.png)

![Contraseñas con hash en slapcat](/imagenes/06-slapcat-hash.png)

![ldapwhoami](/imagenes/07-ldapwhoami.png)

---

## 5. Configuración del cliente

En la máquina `xampp` **no se instala `slapd`**: el cliente no guarda usuarios, solo consulta al servidor.

```bash
sudo hostnamectl set-hostname xampp
sudo apt update
sudo apt install -y ldap-utils libnss-ldapd libpam-ldapd sssd-ldap
```

> Los paquetes `libnss-ldap` y `libpam-ldap` ya no están en las versiones recientes de Ubuntu. Sus sustitutos son `libnss-ldapd` y `libpam-ldapd`, que usan el demonio `nslcd`.

Durante la instalación se indica:

- URI del servidor: `ldap://192.168.0.10/`
- Base de búsqueda: `dc=daw2,dc=com`
- Servicios de NSS: `passwd`, `group` y `shadow`

Queda reflejado en `/etc/nslcd.conf`:

```
uri ldap://192.168.0.10/
base dc=daw2,dc=com
```

![Paquetes del cliente instalados](/imagenes/08-paquetes-cliente.png)

![nslcd.conf](/imagenes/09-nslcd-conf.png)

### `/etc/nsswitch.conf`

Se añade `ldap` al final de las líneas `passwd`, `group` y `shadow`, **sin quitar `systemd`**:

```
passwd:         files systemd ldap sss
group:          files systemd ldap sss
shadow:         files systemd ldap sss
```

![nsswitch.conf](/imagenes/10-nsswitch.png)

El sistema busca primero en los ficheros locales (`/etc/passwd`…), luego en los usuarios internos de systemd y, si no lo encuentra, en el LDAP. Si se sustituye `systemd` por `ldap`, algunos servicios del sistema dejan de encontrar sus usuarios internos y pueden fallar al arrancar (en nuestro caso, la red).

### Creación automática del home

Al final de `/etc/pam.d/common-session`:

```
session required pam_mkhomedir.so skel=/etc/skel umask=077
```

Así, la primera vez que un usuario del LDAP inicia sesión, se le crea su carpeta personal.

![pam_mkhomedir en common-session](/imagenes/11-common-session.png)

```bash
sudo systemctl restart nslcd
```

---

## 6. Comprobación del login centralizado

```bash
grep miacarrera /etc/passwd      # no devuelve nada: no es un usuario local
getent passwd miacarrera         # lo encuentra a través del LDAP
getent group alumnosdaw
```

![getent](/imagenes/12-getent.png)

```bash
su - miacarrera
whoami
pwd
```

Pide la contraseña guardada en el servidor y se crea `/home/miacarrera`.

![su - miacarrera](/imagenes/13-su-miacarrera.png)

---

## 7. XAMPP y aplicación web

### Instalación de XAMPP

```bash
wget -O xampp.run "https://sourceforge.net/projects/xampp/files/XAMPP%20Linux/8.2.12/xampp-linux-x64-8.2.12-0-installer.run/download"
chmod +x xampp.run
sudo ./xampp.run
sudo /opt/lampp/lampp start
```

Si existe el Apache de Ubuntu, se desactiva para que no ocupe el puerto 80:

```bash
sudo systemctl disable --now apache2
```

![XAMPP arrancado](/imagenes/14-xampp-start.png)

![Página de XAMPP en el navegador](/imagenes/15-xampp-navegador.png)

### Extensión LDAP de PHP

```bash
/opt/lampp/bin/php -m | grep ldap
```

Si no aparece, en `/opt/lampp/etc/php.ini` se quita el `;` de `;extension=ldap` y se reinicia:

```bash
sudo /opt/lampp/lampp restart
```

![Extensión LDAP de PHP](/imagenes/16-php-ldap.png)

### Aplicación

Los ficheros están en [`web/`](web/) y en el cliente se copian a `/opt/lampp/htdocs/ldap/`. Se accede en `http://192.168.0.11/ldap/`.

| Fichero | Función |
|---|---|
| `config.php` | IP del servidor (`ldap://192.168.0.10`) y base (`dc=daw2,dc=com`) |
| `login.php` | Formulario de login. Busca el DN del usuario y valida la contraseña con `ldap_bind` contra el LDAP. Si es correcta, guarda el nombre, el DN y la contraseña en la sesión |
| `index.php` | Solo accesible con sesión. Se conecta al LDAP con las credenciales de la sesión y muestra los usuarios. Permite filtrar por OU o buscar por `uid` |
| `logout.php` | Cierra la sesión |

La aplicación no tiene base de datos propia de usuarios ni comprueba la contraseña por su cuenta: **quien la valida es el servidor LDAP**.

### Pruebas

| Prueba | Resultado |
|---|---|
| Abrir `http://192.168.0.11/ldap/` | Redirige al login |
| `miacarrera` + contraseña incorrecta | "Usuario o contraseña incorrectos" |
| `miacarrera` + contraseña correcta | "Sesión iniciada como miacarrera" |
| Todas + Buscar | 3 usuarios |
| Profesores + Buscar | Solo `diegolopez` |
| Alumnos + Buscar | `miacarrera` y `natalypaulino` |
| uid `natalypaulino` + Buscar | Solo Nataly |
| Cerrar sesión | Vuelve al login |

![Ficheros de la aplicación](/imagenes/17-ficheros-web.png)

![Login](/imagenes/18-login.png)

![Contraseña incorrecta](/imagenes/19-login-error.png)

![Sesión iniciada](/imagenes/20-sesion-iniciada.png)

![Todos los usuarios](/imagenes/21-todos.png)

![Filtro profesores](/imagenes/22-profesores.png)

![Filtro alumnos](/imagenes/23-alumnos.png)

![Búsqueda por uid](/imagenes/24-buscar-uid.png)

![Cerrar sesión](/imagenes/25-logout.png)

---

## 8. Scripts de automatización

En [`scripts/`](scripts/):

| Script | Qué hace |
|---|---|
| `.env.example` | Variables de configuración (dominio, base, IP del servidor, contraseña del admin, URL de XAMPP). Se copia a `.env` y se rellena; el `.env` no se sube (está en `.gitignore`) |
| `ldap-server.sh` | Instala `slapd`, responde a `dpkg-reconfigure` de forma automática y carga los tres LDIF |
| `ldap-client.sh` | Instala los paquetes cliente, configura `nslcd`, `nsswitch.conf` y `pam_mkhomedir` |
| `xampp-install.sh` | Instala XAMPP, desactiva el Apache de Ubuntu y copia la aplicación web |

Uso:

```bash
cd scripts
cp .env.example .env
nano .env
chmod +x *.sh
./ldap-server.sh     # en el servidor
./ldap-client.sh     # en el cliente
./xampp-install.sh   # en el cliente
```

---

## 9. Ventajas e inconvenientes

### Ventajas

- **Usuarios centralizados:** se crean una sola vez en el servidor y sirven en todos los clientes.
- **Un solo sitio para cambiar contraseñas:** un `ldappasswd` en el servidor afecta al login de Linux y a la web.
- **Reutilizable por aplicaciones:** cualquier aplicación (como nuestra web en PHP) puede autenticar contra el LDAP sin tener su propia tabla de usuarios.
- **Estructura jerárquica:** las OU permiten organizar los usuarios (profesores/alumnos) y buscar por ramas.

### Inconvenientes

- **Sin cifrado:** la conexión va por `ldap://` (puerto 389) sin StartTLS ni LDAPS, así que usuarios y contraseñas viajan en claro por la red. Lo mismo pasa con la web, que no usa HTTPS.
- **Contraseña en la sesión de PHP:** se guarda para volver a conectarse al LDAP. Se almacena en el servidor (`/opt/lampp/temp/`), pero no se haría así en producción.
- **Punto único de fallo:** si el servidor `ubuntu2` se apaga, nadie del LDAP puede iniciar sesión en el cliente. Habría que añadir un servidor réplica.
- **Configuración delicada del cliente:** un error en `nsswitch.conf` (por ejemplo, quitar `systemd`) puede romper servicios del sistema.

---

## 10. Estructura del repositorio

```
PR0104/
├── README.md
├── .gitignore
├── imagenes/
├── ldif/
│   ├── ou.ldif
│   ├── gr.ldif
│   └── usr.ldif
├── web/
│   ├── config.php
│   ├── index.php
│   ├── login.php
│   └── logout.php
└── scripts/
    ├── .env.example
    ├── ldap-server.sh
    ├── ldap-client.sh
    └── xampp-install.sh
```
